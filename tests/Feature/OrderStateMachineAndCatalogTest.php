<?php

namespace Tests\Feature;

use App\Events\OrderReadyForPickupEvent;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\OrderReadyForPickupNotification;
use App\Services\CartService;
use App\Services\OrderStateMachine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderStateMachineAndCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['customer', 'vendor', 'delivery', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_vendor_cannot_transition_order_into_delivery_stages_and_courier_cannot_use_vendor_stages(): void
    {
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        $courier = User::factory()->create();
        $courier->assignRole('delivery');
        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $order = Order::create([
            'payment_status' => 'paid',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_user_id' => $courier->id,
            'status' => Order::STATUS_READY_FOR_PICKUP,
            'subtotal' => 50,
            'delivery_fee' => 5,
            'total' => 55,
            'customer_name' => $customer->name,
            'customer_phone' => '0599000001',
            'shipping_address' => 'غزة - الرمال',
        ]);

        $sm = app(OrderStateMachine::class);

        $this->expectException(AuthorizationException::class);
        $sm->transition($order, Order::STATUS_OUT_FOR_DELIVERY, $vendor);
    }

    public function test_courier_can_only_execute_delivery_pipeline(): void
    {
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        $courier = User::factory()->create();
        $courier->assignRole('delivery');
        $customer = User::factory()->create();

        $order = Order::create([
            'payment_status' => 'paid',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_user_id' => $courier->id,
            'status' => Order::STATUS_PENDING_CONFIRMATION,
            'subtotal' => 50,
            'delivery_fee' => 5,
            'total' => 55,
            'customer_name' => $customer->name,
            'customer_phone' => '0599000001',
            'shipping_address' => 'غزة',
        ]);

        $sm = app(OrderStateMachine::class);

        try {
            $sm->transition($order, Order::STATUS_PREPARING, $courier);
            $this->fail('Expected AuthorizationException for courier transitioning to preparing.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        Notification::fake();
        $sm->transition($order, Order::STATUS_PREPARING, $vendor);
        $sm->transition($order, Order::STATUS_READY_FOR_PICKUP, $vendor);

        Notification::assertSentTo($courier, OrderReadyForPickupNotification::class);

        $sm->transition($order, Order::STATUS_ASSIGNED, $courier);
        $sm->transition($order, Order::STATUS_OUT_FOR_DELIVERY, $courier);
        $sm->transition($order, Order::STATUS_DELIVERED, $courier);

        $this->assertSame(Order::STATUS_DELIVERED, $order->fresh()->status);
    }

    public function test_ready_for_pickup_dispatches_event(): void
    {
        Event::fake([OrderReadyForPickupEvent::class]);

        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        $customer = User::factory()->create();

        $order = Order::create([
            'payment_status' => 'paid',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'status' => Order::STATUS_PREPARING,
            'subtotal' => 40,
            'delivery_fee' => 5,
            'total' => 45,
            'customer_name' => $customer->name,
            'customer_phone' => '0599000001',
            'shipping_address' => 'غزة',
        ]);

        app(OrderStateMachine::class)->transition($order, Order::STATUS_READY_FOR_PICKUP, $vendor);

        Event::assertDispatched(OrderReadyForPickupEvent::class, fn ($e) => $e->order->id === $order->id);
    }

    public function test_catalog_only_vendor_blocks_cart_add_and_hides_add_to_cart_button(): void
    {
        $zone = DeliveryZone::create(['name' => 'غزة', 'delivery_fee' => 5, 'is_active' => true]);
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');

        $profile = VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر العرض',
            'store_type' => 'grocery',
            'zone_id' => $zone->id,
            'is_active' => true,
            'is_approved' => true,
            'is_delivery_enabled' => false,
        ]);

        $category = Category::create(['name' => 'عام', 'slug' => 'general-cat', 'is_active' => true]);

        $product = Product::create([
            'user_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'منتج للعرض فقط',
            'price' => 25,
            'stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->get(route('stores.show', $profile));
        $response->assertOk();
        $response->assertSee('وضع العرض فقط');
        $response->assertDontSee('أضف للسلة');

        $customer = User::factory()->create();
        $this->expectException(\RuntimeException::class);
        app(CartService::class)->add($customer, $product, 1);
    }
}
