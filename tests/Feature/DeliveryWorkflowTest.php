<?php

namespace Tests\Feature;

use App\Filament\Vendor\Resources\Orders\Pages\ListOrders;
use App\Livewire\OrderAlerts;
use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\OrderAssignedToDriver;
use App\Notifications\OrderStatusChanged;
use App\Services\DeliveryAssignment;
use App\Services\OrderStateMachine;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected DeliveryZone $north;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = DeliveryZone::create(['name' => 'الشمال', 'slug' => 'north', 'sort_order' => 1]);
    }

    protected function makeOrder(array $overrides = []): Order
    {
        $customer = User::factory()->create();
        $vendor = User::factory()->create();

        return Order::create(array_merge([
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_zone_id' => $this->north->id,
            'status' => Order::STATUS_READY,
            'subtotal' => 30,
            'delivery_fee' => 5,
            'total' => 35,
            'customer_name' => 'زبون',
            'customer_phone' => '0599000000',
            'shipping_address' => 'غزة',
            'payment_method' => 'jawwal_pay',
            'payment_status' => 'paid',
        ], $overrides));
    }

    protected function driver(?DeliveryCompany $company = null): User
    {
        $user = User::factory()->create();

        DeliveryProfile::create([
            'user_id' => $user->id,
            'company_id' => $company?->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $this->north->id,
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_checkout_and_pickup_send_one_actionable_alert_per_stage_to_the_right_people(): void
    {
        DeliveryRate::create(['customer_zone_id' => $this->north->id, 'vendor_zone_id' => $this->north->id, 'fee' => 5]);
        $manager = User::factory()->create();
        $company = DeliveryCompany::create([
            'name' => 'شركة الشمال', 'zone_id' => $this->north->id, 'manager_id' => $manager->id, 'is_active' => true,
        ]);
        $driver = $this->driver($company);
        $otherDriver = $this->driver($company);
        $vendor = User::factory()->create();
        $vendor->assignRole(Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']));
        VendorProfile::create([
            'user_id' => $vendor->id, 'store_name' => 'متجر الشمال', 'store_type' => 'supermarket',
            'zone_id' => $this->north->id, 'is_active' => true,
        ]);
        $product = Product::create([
            'user_id' => $vendor->id, 'name' => 'منتج', 'price' => 10, 'stock' => 20, 'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create())->post(route('cart.add', $product));
        $this->post(route('checkout.store'), [
            'customer_name' => 'زبون', 'customer_phone' => '0599000000', 'delivery_zone_id' => $this->north->id,
            'shipping_address' => 'غزة - الشمال', 'payment_method' => 'cash_on_delivery',
        ])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame($driver->id, $order->delivery_user_id);
        foreach (['vendor' => $vendor, 'company' => $manager, 'delivery' => $driver] as $panel => $recipient) {
            $this->assertSame($panel, $recipient->notifications()->sole()->data['panel']);
            Livewire::actingAs($recipient->refresh())->test(OrderAlerts::class)
                ->call('checkOrders')
                ->assertDispatched('order-toasts', fn ($event, $data) => count($data['alerts']) === 1
                    && $data['alerts'][0]['url'] === "/{$panel}/orders/{$order->id}/edit"
                    && ! $data['alerts'][0]['ready'])
                ->call('checkOrders')->assertNotDispatched('order-toasts');
            $this->get("/{$panel}/orders/{$order->id}/edit")->assertOk()->assertSee('wire:poll.5s="checkOrders"', false);
        }
        $this->assertStringContainsString('انتظر', $driver->unreadNotifications()->sole()->data['body']);

        $machine = app(OrderStateMachine::class);
        $machine->transition($order, Order::STATUS_PREPARING, $vendor);
        $staleTab = $order->fresh();
        $machine->transition($order, Order::STATUS_READY, $vendor);
        $machine->transition($staleTab, Order::STATUS_READY, $vendor);
        foreach ([$driver, $manager] as $recipient) {
            $this->assertSame(2, $recipient->unreadNotifications()->count());
            Livewire::actingAs($recipient)->test(OrderAlerts::class)
                ->call('checkOrders')
                ->assertDispatched('order-toasts', fn ($event, $data) => count($data['alerts']) === 1
                    && $data['alerts'][0]['ready']);
        }
        $this->assertSame(0, $otherDriver->notifications()->count());

        Filament::setCurrentPanel(Filament::getPanel('delivery'));
        Livewire::actingAs($driver)->test(DatabaseNotifications::class)
            ->assertSee('طلب جاهز للاستلام')->assertSee('متجر الشمال');
        $this->get('/delivery/orders')->assertOk()->assertSee('wire:poll.5s="checkOrders"', false);
    }

    public function test_busy_independent_driver_gets_ready_order_first_then_next_waiting_order_on_release(): void
    {
        $driver = $this->driver();
        $current = $this->makeOrder(['delivery_user_id' => $driver->id, 'status' => Order::STATUS_SHIPPED]);
        $waiting = $this->makeOrder(['status' => Order::STATUS_PENDING]);
        $ready = $this->makeOrder();
        $assignment = app(DeliveryAssignment::class);
        $this->assertNull($assignment->assignDriver($waiting));
        $this->assertNull($assignment->assignDriver($ready));
        $this->assertSame(0, $driver->notifications()->count());
        $this->assertArrayNotHasKey($driver->id, DeliveryProfile::availableDriverOptions(null, $waiting));

        app(OrderStateMachine::class)->transition($current, Order::STATUS_DELIVERED);
        $this->assertSame($driver->id, $ready->refresh()->delivery_user_id);
        $this->assertArrayHasKey($driver->id, DeliveryProfile::availableDriverOptions(null, $ready));
        $this->assertNull($waiting->refresh()->delivery_user_id);
        $this->assertSame('ready', $driver->notifications()->sole()->data['stage']);

        app(OrderStateMachine::class)->transition($ready, Order::STATUS_CANCELLED);
        $this->assertSame($driver->id, $waiting->refresh()->delivery_user_id);
        Livewire::actingAs($driver->refresh())->test(OrderAlerts::class)
            ->call('checkOrders')
            ->assertDispatched('order-toasts', fn ($event, $data) => count($data['alerts']) === 1
                && $data['alerts'][0]['order'] === $waiting->id && ! $data['alerts'][0]['ready']);
    }

    public function test_stale_waiting_and_reassigned_driver_alerts_are_suppressed(): void
    {
        $first = $this->driver();
        $second = $this->driver();
        $order = $this->makeOrder(['status' => Order::STATUS_PREPARING]);
        $assignment = app(DeliveryAssignment::class);
        $assignment->dispatch($order);
        $assignment->rejectByDriver($order, $first);
        $order->refresh()->update(['status' => Order::STATUS_READY]);

        Livewire::actingAs($first->refresh())->test(OrderAlerts::class)
            ->call('checkOrders')->assertNotDispatched('order-toasts');
        Livewire::actingAs($second->refresh())->test(OrderAlerts::class)
            ->call('checkOrders')
            ->assertDispatched('order-toasts', fn ($event, $data) => count($data['alerts']) === 1
                && $data['alerts'][0]['ready']);
    }

    public function test_pickup_replaces_an_inactive_driver_and_skips_the_waiting_alert_for_the_replacement(): void
    {
        $first = $this->driver();
        $second = $this->driver();
        $order = $this->makeOrder(['status' => Order::STATUS_PREPARING]);
        app(DeliveryAssignment::class)->dispatch($order);
        $this->assertSame($first->id, $order->delivery_user_id);
        $first->deliveryProfile->update(['is_active' => false]);

        app(OrderStateMachine::class)->transition($order, Order::STATUS_READY);
        $this->assertSame($second->id, $order->delivery_user_id);
        $this->assertSame('waiting', $first->notifications()->sole()->data['stage']);
        $this->assertSame('ready', $second->notifications()->sole()->data['stage']);

        $this->travel(3)->minutes();
        Livewire::actingAs($second->refresh())->test(OrderAlerts::class)
            ->call('checkOrders')->assertNotDispatched('order-toasts');
        $this->assertSame(1, $second->unreadNotifications()->count());
    }

    public function test_free_company_driver_is_assigned_first(): void
    {
        Notification::fake();

        $company = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $this->north->id, 'is_active' => true]);
        $companyDriver = $this->driver($company);
        $independent = $this->driver();

        $order = $this->makeOrder(['delivery_company_id' => $company->id]);

        $assigned = app(DeliveryAssignment::class)->assignDriver($order);

        $this->assertNotNull($assigned);
        $this->assertSame($companyDriver->id, $assigned->id);
        $this->assertSame($companyDriver->id, $order->fresh()->delivery_user_id);

        Notification::assertSentTo($companyDriver, OrderAssignedToDriver::class);
    }

    public function test_busy_company_driver_falls_back_to_independent_driver(): void
    {
        Notification::fake();

        $company = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $this->north->id, 'is_active' => true]);
        $companyDriver = $this->driver($company);
        $independent = $this->driver();

        // المندوب التابع للشركة مشغول بطلب آخر
        $this->makeOrder([
            'delivery_company_id' => $company->id,
            'delivery_user_id' => $companyDriver->id,
            'status' => Order::STATUS_SHIPPED,
        ]);

        $order = $this->makeOrder(['delivery_company_id' => $company->id]);

        $assigned = app(DeliveryAssignment::class)->assignDriver($order);

        $this->assertSame($independent->id, $assigned?->id);
    }

    public function test_no_free_driver_returns_null(): void
    {
        $company = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $this->north->id, 'is_active' => true]);
        $driver = $this->driver($company);

        $this->makeOrder([
            'delivery_company_id' => $company->id,
            'delivery_user_id' => $driver->id,
            'status' => Order::STATUS_SHIPPED,
        ]);

        $order = $this->makeOrder(['delivery_company_id' => $company->id]);

        $this->assertNull(app(DeliveryAssignment::class)->assignDriver($order));
        $this->assertNull($order->fresh()->delivery_user_id);
    }

    public function test_status_change_notifies_customer(): void
    {
        Notification::fake();

        $order = $this->makeOrder(['status' => Order::STATUS_PENDING]);
        $customer = $order->customer;

        $order->update(['status' => Order::STATUS_CONFIRMED]);

        Notification::assertSentTo($customer, OrderStatusChanged::class);
    }

    public function test_vendor_can_mark_order_as_ready_from_panel(): void
    {
        Notification::fake();

        $vendor = User::factory()->create();
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر البائع',
            'store_type' => 'supermarket',
            'zone_id' => $this->north->id,
            'is_active' => true,
        ]);

        $company = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $this->north->id, 'is_active' => true]);
        $driver = $this->driver($company);

        $order = $this->makeOrder([
            'vendor_id' => $vendor->id,
            'delivery_company_id' => $company->id,
            'status' => Order::STATUS_PENDING,
        ]);

        Livewire::actingAs($vendor)
            ->test(ListOrders::class)
            ->callAction(TestAction::make('markReady')->table($order));

        $order->refresh();

        $this->assertSame(Order::STATUS_READY, $order->status);
        $this->assertSame($driver->id, $order->delivery_user_id);
        Notification::assertSentTo($driver, OrderAssignedToDriver::class);
    }
}
