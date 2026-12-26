<?php

namespace Tests\Feature;

use App\Filament\Company\Widgets\Coverage;
use App\Filament\Delivery\Widgets\DriverDesk;
use App\Filament\Widgets\DispatchQueue;
use App\Livewire\ChatWidget;
use App\Models\Conversation;
use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\DeliveryAssignment;
use App\Services\DeliveryFeeCalculator;
use App\Services\DeliveryHandoffs;
use App\Services\Fulfilment;
use App\Services\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private User $shop;

    private User $buyer;

    private Product $product;

    private int $north;

    private int $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->north = DeliveryZone::create(['name' => 'الشمال', 'slug' => 'north'])->id;
        $this->south = DeliveryZone::create(['name' => 'الجنوب', 'slug' => 'south'])->id;
        $this->shop = User::factory()->create()->refresh();
        $this->shop->assignRole(Role::findOrCreate('vendor'));
        $this->buyer = User::factory()->create()->refresh();
        VendorProfile::create(['user_id' => $this->shop->id, 'store_name' => 'الصباح', 'zone_id' => $this->north, 'store_type' => 'supermarket', 'is_active' => true]);
        $this->product = $this->shop->products()->create(['name' => 'مطرقة', 'stock' => 1, 'price' => 30, 'is_active' => true]);
        foreach ([[$this->north, $this->south, 8], [$this->south, $this->north, 6]] as [$from,$to,$price]) {
            DeliveryRate::create(['vendor_zone_id' => $from, 'customer_zone_id' => $to, 'fee' => $price]);
        }
    }

    private function driver(int $zone, ?DeliveryCompany $company = null, array $extra = []): DeliveryProfile
    {
        return DeliveryProfile::create($extra + ['user_id' => User::factory()->create()->id, 'zone_id' => $zone, 'type' => 'driver', 'company_id' => $company?->id, 'is_active' => true])->refresh();
    }

    private function order(string $mode = 'delivery'): Order
    {
        $this->actingAs($this->buyer)->post(route('cart.add', $this->product));
        $this->get(route('checkout.index'))->assertOk()->assertSee('سأستلم بنفسي');
        $fields = ['customer_name' => 'مشتري', 'customer_phone' => '0599000001', 'payment_method' => 'cash_on_delivery', 'fulfilment' => $mode];
        if ($mode !== 'pickup') {
            $fields += ['delivery_zone_id' => $this->south, 'shipping_address' => 'خان يونس', 'approved_fee' => 14];
        }
        $this->post(route('checkout.store'), $fields)->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_cross_region_waits_for_origin_and_retries_on_hire(): void
    {
        $this->driver($this->south);
        $this->driver($this->north, null, ['destinations' => [$this->north]]);
        $order = $this->order();
        $this->assertNull($order->delivery_user_id);
        $driver = $this->driver($this->north);
        $this->assertSame($driver->user_id, $order->refresh()->delivery_user_id);
        $this->assertDatabaseHas('dispatch_history', ['driver_id' => $driver->user_id]);
        $this->assertSame(1, $driver->user->notifications()->count());
        $this->get(route('orders.tracking', $order))->assertOk()->assertSee($driver->user->name);
        app(DeliveryAssignment::class)->retryWaiting();
        $this->assertSame(1, $driver->user->notifications()->count());
    }

    public function test_company_coverage_wins_and_busy_or_paused_drivers_are_excluded(): void
    {
        $independent = $this->driver($this->north);
        $company = DeliveryCompany::create(['name' => 'القدس', 'zone_id' => $this->south, 'pickup_zones' => [$this->north], 'destinations' => [$this->south], 'is_active' => true]);
        $this->driver($this->north, $company, ['availability' => 'break']);
        $driver = $this->driver($this->north, $company);
        $first = $this->order();
        $this->assertSame($driver->user_id, $first->delivery_user_id);
        $this->product->refresh()->update(['stock' => 1]);
        $second = $this->order();
        $this->assertSame($independent->user_id, $second->delivery_user_id);
        $this->assertNull($second->delivery_company_id);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $this->expectException(ValidationException::class);
        app(Fulfilment::class)->savePanel($second, ['delivery_user_id' => $driver->user_id, 'delivery_company_id' => $company->id], $admin, 'admin');
    }

    public function test_pickup_code_is_private_and_one_use(): void
    {
        $this->driver($this->north);
        $order = $this->order('pickup');
        $this->assertSame(0.0, (float) $order->delivery_fee);
        $this->assertSame('30.00', $order->total);
        $this->assertNull($order->delivery_user_id);
        $this->assertArrayNotHasKey('pickup_code', $order->toArray());
        $this->assertNotSame($order->pickup_code, $order->getRawOriginal('pickup_code'));
        $this->get(route('orders.tracking', $order))->assertOk()->assertSee($order->pickup_code);
        app(OrderStateMachine::class)->transition($order, Order::STATUS_READY, $this->shop);
        $this->assertNull($order->delivery_user_id);
        $service = app(Fulfilment::class);
        try {
            $service->collect($order, $this->shop, '0000');
            $this->fail();
        } catch (ValidationException) {
        }
        $code = $order->pickup_code;
        $service->collect($order, $this->shop, $code);
        $this->assertSame(Order::STATUS_DELIVERED, $order->refresh()->status);
        $this->assertNull($order->pickup_code);
        $this->expectException(ValidationException::class);
        $service->collect($order, $this->shop, $code);
    }

    public function test_cancel_pickup_releases_stock_once_and_notifies_watcher(): void
    {
        $order = $this->order('pickup');
        $this->assertSame(0, $this->product->refresh()->stock);
        $this->get(route('stores.show', $this->shop->vendorProfile))->assertOk()->assertSee('نفدت الكمية');
        $this->post(route('stock.watch', $this->product));
        $this->post(route('stock.watch', $this->product));
        $this->assertDatabaseCount('stock_watches', 1);
        for ($i = 0; $i < 2; $i++) {
            app(OrderStateMachine::class)->transition($order, Order::STATUS_CANCELLED, $this->shop);
        }
        $this->assertSame(1, $this->product->refresh()->stock);
        $this->assertDatabaseCount('stock_watches', 0);
        $this->assertSame(1, $this->buyer->notifications()->where('data->catalog_id', $this->product->id)->count());
    }

    public function test_express_cost_is_quoted_and_reserves_remote_driver(): void
    {
        $driver = $this->driver($this->south);
        $order = $this->order('express');
        $this->assertSame(14.0, (float) $order->delivery_fee);
        $this->assertSame($driver->user_id, $order->delivery_user_id);
    }

    public function test_driver_and_company_settings(): void
    {
        $manager = User::factory()->create()->refresh();
        $company = DeliveryCompany::create(['name' => 'غزة', 'manager_id' => $manager->id, 'zone_id' => $this->north, 'is_active' => true]);
        Livewire::actingAs($manager->refresh())->test(Coverage::class)->set('settings.pickup_zones', [$this->south])->call('save')->assertHasNoErrors();
        $this->assertEquals([$this->south], $company->refresh()->pickup_zones);
        $profile = $this->driver($this->north, $company);
        Livewire::actingAs($profile->user)->test(DriverDesk::class)->set('settings.vehicle_type', 'مشي')->set('settings.eta_minutes', 20)->set('settings.availability', 'break')->call('save')->assertHasNoErrors();
        $this->assertSame(20, $profile->refresh()->eta_minutes);
    }

    public function test_three_origins_by_three_destinations_follow_store_not_customer(): void
    {
        $middle = DeliveryZone::create(['name' => 'الوسطى', 'slug' => 'central'])->id;
        $drivers = [];
        foreach ([$this->north, $middle, $this->south] as $zone) {
            $drivers[$zone] = $this->driver($zone);
        }
        foreach ($drivers as $from => $expected) {
            foreach (array_keys($drivers) as $to) {
                $probe = new Order(['vendor_id' => $this->shop->id, 'origin_zone_id' => $from, 'delivery_zone_id' => $to, 'fulfilment' => 'delivery']);
                [$eligible] = app(DeliveryAssignment::class)->candidates($probe);
                $this->assertSame($expected->user_id, $eligible->sole()->user_id);
            }
        }
    }

    public function test_nearby_driver_wins_when_both_have_coordinates(): void
    {
        $this->shop->vendorProfile->update(['latitude' => 31.51, 'longitude' => 34.45]);
        $this->driver($this->north, null, ['base_latitude' => 31.59, 'base_longitude' => 34.42]);
        $near = $this->driver($this->north, null, ['base_latitude' => 31.511, 'base_longitude' => 34.451]);
        $this->assertSame($near->user_id, $this->order()->delivery_user_id);
    }

    public function test_express_rejects_unapproved_amount_and_preserves_stock(): void
    {
        $this->driver($this->south);
        $this->actingAs($this->buyer)->post(route('cart.add', $this->product));
        $this->post(route('checkout.store'), ['customer_name' => 'مشتري', 'customer_phone' => '0599000001', 'payment_method' => 'cash_on_delivery',
            'fulfilment' => 'express', 'delivery_zone_id' => $this->south, 'shipping_address' => 'خان يونس', 'approved_fee' => 8])->assertSessionHas('error');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $this->product->refresh()->stock);
    }

    public function test_driver_returns_from_break_and_oldest_order_is_claimed(): void
    {
        $profile = $this->driver($this->north, null, ['availability' => 'break']);
        $first = $this->order();
        $this->product->refresh()->update(['stock' => 1]);
        $second = $this->order();
        $profile->update(['availability' => 'available']);
        $this->assertSame($profile->user_id, $first->refresh()->delivery_user_id);
        $this->assertNull($second->refresh()->delivery_user_id);
        $first->update(['status' => Order::STATUS_DELIVERED]);
        $this->assertSame($profile->user_id, $second->refresh()->delivery_user_id);
    }

    public function test_cancellation_belongs_to_buyer_and_sold_out_cannot_be_bought(): void
    {
        $order = $this->order('pickup');
        $this->actingAs($this->shop)->post(route('orders.cancel-pickup', $order))->assertForbidden();
        $this->actingAs($this->buyer)->post(route('cart.add', $this->product));
        $this->assertDatabaseCount('cart_items', 0);
        $this->post(route('orders.cancel-pickup', $order))->assertRedirect();
        $this->post(route('orders.cancel-pickup', $order))->assertStatus(409);
        $this->assertSame(1, $this->product->refresh()->stock);
    }

    public function test_operational_widgets_and_status_tracking(): void
    {
        $order = $this->order();
        $admin = User::factory()->create()->refresh();
        $admin->assignRole(Role::findOrCreate('admin'));
        Livewire::actingAs($admin)->test(DispatchQueue::class)->assertSee($order->order_number)->call('retry');
        $this->get('/admin/orders/'.$order->id.'/edit')->assertOk();
        $this->actingAs($this->buyer)->getJson(route('orders.status', $order))->assertJsonPath('driver_id', null);
        $profile = $this->driver($this->north);
        $this->getJson(route('orders.status', $order))->assertJsonPath('driver_id', $profile->user_id);
    }

    public function test_local_multi_store_discount_preserves_separate_fees(): void
    {
        DeliveryRate::create(['vendor_zone_id' => $this->north, 'customer_zone_id' => $this->north, 'fee' => 5]);
        $second = User::factory()->create();
        VendorProfile::create(['user_id' => $second->id, 'store_name' => 'متجر ثان', 'zone_id' => $this->north, 'store_type' => 'supermarket', 'is_active' => true]);
        $third = User::factory()->create();
        VendorProfile::create(['user_id' => $third->id, 'store_name' => 'متجر ثالث', 'zone_id' => $this->south, 'store_type' => 'supermarket', 'is_active' => true]);
        $calculator = app(DeliveryFeeCalculator::class);
        $first = (object) ['vendor' => $this->shop];
        $this->assertSame([$this->shop->id => 5.0], $calculator->quote(collect([$first]), $this->north, 'delivery'));
        $this->assertSame([$this->shop->id => 3.0, $second->id => 3.0, $third->id => 6.0],
            $calculator->quote(collect([$first, (object) ['vendor' => $second], (object) ['vendor' => $third]]), $this->north, 'delivery'));
    }

    public function test_handoff_allocates_completed_delivery_fee_without_changing_invoice(): void
    {
        $middle = DeliveryZone::create(['name' => 'الوسطى', 'slug' => 'central']);
        $sender = $this->driver($this->north);
        $receiver = $this->driver($middle->id);
        $order = $this->order();
        $order->update(['status' => Order::STATUS_SHIPPED, 'delivery_fee' => 15, 'total' => 45]);
        $service = app(DeliveryHandoffs::class);
        $service->addPoint($sender, $middle->id, 'نقطة اختبار');
        $point = DB::table('delivery_meeting_points')->first();
        $service->offer($order->id, $point->id, $sender, $receiver->user_id);
        $this->assertSame($sender->user_id, $order->refresh()->delivery_user_id);
        $service->respond($service->pending()->first()->id, $receiver, true);
        $this->assertSame($receiver->user_id, $order->refresh()->delivery_user_id);
        $this->assertSame(0.0, $service->dailyShare($sender->user_id));
        $order->update(['status' => Order::STATUS_DELIVERED, 'delivered_at' => now()]);
        $this->assertSame('45.00', $order->refresh()->total);
        $this->assertSame(5.0, $service->dailyShare($sender->user_id));
        $this->assertSame(10.0, $service->dailyShare($receiver->user_id));
    }

    public function test_thread_fetches_thirty_at_a_time(): void
    {
        $chat = Conversation::create(['participant_one_id' => $this->buyer->id, 'participant_two_id' => $this->shop->id, 'channel_type' => 'user_user']);
        for ($i = 1; $i <= 65; $i++) {
            $chat->messages()->create(['sender_id' => $this->shop->id, 'body' => 'row-'.$i.'-end']);
        }
        Livewire::actingAs($this->buyer)->test(ChatWidget::class, ['embedded' => true])->call('selectConversation', $chat->id)
            ->assertSee('row-36-end')->assertDontSee('row-35-end')->call('loadOlder')->assertSee('row-6-end')
            ->assertDontSee('row-5-end')->call('loadOlder')->assertSee('row-1-end');
    }
}
