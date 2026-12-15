<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\OrderAssignedToCompany;
use App\Notifications\OrderAssignedToDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DeliveryAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function zone(string $name, string $slug): DeliveryZone
    {
        return DeliveryZone::create(['name' => $name, 'slug' => $slug, 'sort_order' => 1]);
    }

    protected function orderWithZone(DeliveryZone $zone): Order
    {
        $customer = User::factory()->create();
        $vendor = User::factory()->create();

        return Order::create([
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_zone_id' => $zone->id,
            'subtotal' => 30,
            'delivery_fee' => 5,
            'total' => 35,
            'customer_name' => 'زبون',
            'customer_phone' => '0599000000',
            'shipping_address' => 'غزة',
            'payment_method' => 'jawwal_pay',
            'payment_status' => 'paid',
        ]);
    }

    public function test_order_is_assigned_to_company_in_same_zone(): void
    {
        $north = $this->zone('الشمال', 'north');
        $central = $this->zone('الوسطى', 'central');

        DeliveryCompany::create(['name' => 'شركة الوسطى', 'zone_id' => $central->id, 'is_active' => true]);
        $northCompany = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $north->id, 'is_active' => true]);

        $order = $this->orderWithZone($north);

        $assigned = app(\App\Services\DeliveryAssignment::class)->assignCompany($order);

        $this->assertNotNull($assigned);
        $this->assertSame($northCompany->id, $order->fresh()->delivery_company_id);
    }

    public function test_manager_is_notified_when_company_assigned(): void
    {
        Notification::fake();

        $north = $this->zone('الشمال', 'north');
        $manager = User::factory()->create();

        DeliveryCompany::create([
            'name' => 'شركة الشمال',
            'zone_id' => $north->id,
            'manager_id' => $manager->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($north);
        $assignment = app(\App\Services\DeliveryAssignment::class);
        $assignment->assignCompany($order);
        $assignment->notifyCompanyManager($order->fresh(['deliveryCompany.manager']));

        Notification::assertSentTo($manager, OrderAssignedToCompany::class);
    }

    public function test_driver_is_notified_when_assigned(): void
    {
        Notification::fake();

        $north = $this->zone('الشمال', 'north');
        $driver = User::factory()->create();

        $order = $this->orderWithZone($north);

        $order->update(['delivery_user_id' => $driver->id]);

        Notification::assertSentTo($driver, OrderAssignedToDriver::class);
    }

    public function test_checkout_assigns_company_by_delivery_zone(): void
    {
        Notification::fake();

        $north = $this->zone('الشمال', 'north');
        DeliveryRate::create(['customer_zone_id' => $north->id, 'vendor_zone_id' => $north->id, 'fee' => 5]);

        $manager = User::factory()->create();
        $company = DeliveryCompany::create([
            'name' => 'شركة الشمال',
            'zone_id' => $north->id,
            'manager_id' => $manager->id,
            'is_active' => true,
        ]);

        $customer = User::factory()->create();
        $vendor = User::factory()->create();

        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر',
            'store_type' => 'supermarket',
            'zone_id' => $north->id,
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $vendor->id,
            'name' => 'منتج',
            'price' => 10,
            'stock' => 20,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('cart.add', $product));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'customer_name' => 'زبون',
            'customer_phone' => '0599000000',
            'delivery_zone_id' => $north->id,
            'shipping_address' => 'غزة - الشمال',
            'payment_method' => 'jawwal_pay',
        ]);

        $order = Order::firstOrFail();
        $this->assertSame($company->id, $order->delivery_company_id);
        Notification::assertSentTo($manager, OrderAssignedToCompany::class);
    }

    public function test_when_no_company_available_cascades_to_independent_driver_in_zone(): void
    {
        $north = $this->zone('الشمال', 'north-no-co');
        $driverUser = User::factory()->create();

        DeliveryProfile::create([
            'user_id' => $driverUser->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $north->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($north);

        $assignment = app(\App\Services\DeliveryAssignment::class);
        $assigned = $assignment->dispatch($order);

        $this->assertTrue($assigned);
        $this->assertNull($order->fresh()->delivery_company_id);
        $this->assertSame($driverUser->id, $order->fresh()->delivery_user_id);
    }

    public function test_company_rejection_cascades_to_nearby_company_without_looping(): void
    {
        $parentRegion = DeliveryZone::create(['name' => 'محافظة الشمال', 'slug' => 'p-north', 'sort_order' => 1]);
        $zone1 = DeliveryZone::create(['name' => 'بيت لاهيا', 'slug' => 'z-beit-lahia', 'parent_id' => $parentRegion->id, 'sort_order' => 1]);
        $zone2 = DeliveryZone::create(['name' => 'جباليا', 'slug' => 'z-jabalia', 'parent_id' => $parentRegion->id, 'sort_order' => 2]);

        $co1 = DeliveryCompany::create(['name' => 'شركة بيت لاهيا', 'zone_id' => $zone1->id, 'is_active' => true]);
        $co2 = DeliveryCompany::create(['name' => 'شركة جباليا', 'zone_id' => $zone2->id, 'is_active' => true]);

        $order = $this->orderWithZone($zone1);

        $assignment = app(\App\Services\DeliveryAssignment::class);
        $assignment->dispatch($order);

        $this->assertSame($co1->id, $order->fresh()->delivery_company_id);

        // شركة 1 ترفض الطلب
        $assignment->rejectByCompany($order->fresh(), $co1, 'ضغط طلبات');
        $fresh = $order->fresh();

        // يجب أن تسند للشركة في المنطقة المجاورة
        $this->assertSame($co2->id, $fresh->delivery_company_id);
        $this->assertContains($co1->id, $fresh->rejected_delivery_company_ids);
        $this->assertSame('ضغط طلبات', $fresh->delivery_rejection_reason);

        // شركة 2 ترفض أيضاً
        $assignment->rejectByCompany($fresh, $co2, 'لا يتوفر سائق');
        $fresh2 = $order->fresh();

        $this->assertNull($fresh2->delivery_company_id);
        $this->assertContains($co1->id, $fresh2->rejected_delivery_company_ids);
        $this->assertContains($co2->id, $fresh2->rejected_delivery_company_ids);
    }

    public function test_interactive_ajax_accept_and_reject_flow_for_company(): void
    {
        $north = $this->zone('الشمال', 'north-ajax');
        $manager = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery_manager', 'guard_name' => 'web']);
        $manager->assignRole('delivery_manager');

        $company = DeliveryCompany::create([
            'name' => 'شركة الشمال',
            'zone_id' => $north->id,
            'manager_id' => $manager->id,
            'is_active' => true,
        ]);

        $manager->deliveryProfile()->update(['zone_id' => $north->id, 'is_active' => true]);

        $order = $this->orderWithZone($north);
        $order->update(['delivery_company_id' => $company->id]);

        // اختبار قبول الطلب عبر AJAX
        $response = $this->actingAs($manager)->postJson(route('company.orders.accept', $order));
        $response->assertSuccessful()->assertJson(['success' => true]);
        $this->assertNotNull($order->fresh()->delivery_accepted_at);

        // تفريغ القبول لاختبار الرفض
        $order->update(['delivery_accepted_at' => null]);

        // اختبار رفض الطلب عبر AJAX
        $rejectResponse = $this->actingAs($manager)->postJson(route('company.orders.reject', $order), [
            'reason' => 'عطل فني في المركبات',
        ]);
        $rejectResponse->assertSuccessful()->assertJson(['success' => true]);
        $this->assertNull($order->fresh()->delivery_company_id);
        $this->assertContains($company->id, $order->fresh()->rejected_delivery_company_ids);
    }

    public function test_interactive_ajax_accept_and_reject_flow_for_driver(): void
    {
        $north = $this->zone('الشمال', 'north-driver-ajax');
        $driver = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery', 'guard_name' => 'web']);
        $driver->assignRole('delivery');

        DeliveryProfile::create([
            'user_id' => $driver->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $north->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($north);
        $order->update(['delivery_user_id' => $driver->id]);

        // قبول المندوب
        $response = $this->actingAs($driver)->postJson(route('delivery.orders.accept', $order));
        $response->assertSuccessful()->assertJson(['success' => true]);
        $this->assertNotNull($order->fresh()->delivery_accepted_at);

        // تفريغ القبول لاختبار الرفض
        $order->update(['delivery_accepted_at' => null]);

        // اعتذار المندوب
        $rejectResponse = $this->actingAs($driver)->postJson(route('delivery.orders.reject', $order), [
            'reason' => 'وعكة صحية طارئة',
        ]);
        $rejectResponse->assertSuccessful()->assertJson(['success' => true]);
        $this->assertNull($order->fresh()->delivery_user_id);
        $this->assertContains($driver->id, $order->fresh()->rejected_delivery_driver_ids);
    }

    public function test_when_driver_rejects_cascades_to_next_driver_in_same_company(): void
    {
        $north = $this->zone('الشمال', 'north-multi-driver');
        $company = DeliveryCompany::create(['name' => 'شركة الشمال', 'zone_id' => $north->id, 'is_active' => true]);

        $driver1 = User::factory()->create();
        $driver2 = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery', 'guard_name' => 'web']);
        $driver1->assignRole('delivery');
        $driver2->assignRole('delivery');

        DeliveryProfile::create([
            'user_id' => $driver1->id,
            'company_id' => $company->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $north->id,
            'is_active' => true,
        ]);

        DeliveryProfile::create([
            'user_id' => $driver2->id,
            'company_id' => $company->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $north->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($north);
        $order->update([
            'delivery_company_id' => $company->id,
            'delivery_user_id' => $driver1->id,
        ]);

        $assignment = app(\App\Services\DeliveryAssignment::class);
        $assignment->rejectByDriver($order, $driver1, 'عطل بالدراجة');

        $fresh = $order->fresh();
        // الطلب ما زال مع الشركة ولكن المندوب تحول للمندوب الثاني
        $this->assertSame($company->id, $fresh->delivery_company_id);
        $this->assertSame($driver2->id, $fresh->delivery_user_id);
        $this->assertContains($driver1->id, $fresh->rejected_delivery_driver_ids);
    }

    public function test_when_company_rejects_order_it_detaches_previous_driver_and_cascades(): void
    {
        $parent = DeliveryZone::create(['name' => 'محافظة غزة', 'slug' => 'p-gaza', 'sort_order' => 1]);
        $zone1 = DeliveryZone::create(['name' => 'الرمال', 'slug' => 'z-remal', 'parent_id' => $parent->id, 'sort_order' => 1]);
        $zone2 = DeliveryZone::create(['name' => 'النصر', 'slug' => 'z-nasr', 'parent_id' => $parent->id, 'sort_order' => 2]);

        $co1 = DeliveryCompany::create(['name' => 'شركة الرمال', 'zone_id' => $zone1->id, 'is_active' => true]);
        $co2 = DeliveryCompany::create(['name' => 'شركة النصر', 'zone_id' => $zone2->id, 'is_active' => true]);

        $drv1 = User::factory()->create();
        DeliveryProfile::create([
            'user_id' => $drv1->id,
            'company_id' => $co1->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $zone1->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($zone1);
        $order->update([
            'delivery_company_id' => $co1->id,
            'delivery_user_id' => $drv1->id,
        ]);

        $assignment = app(\App\Services\DeliveryAssignment::class);
        $assignment->rejectByCompany($order, $co1, 'لا قدرة تشغيلية');

        $fresh = $order->fresh();
        $this->assertSame($co2->id, $fresh->delivery_company_id);
        $this->assertNull($fresh->delivery_user_id);
        $this->assertContains($co1->id, $fresh->rejected_delivery_company_ids);
    }

    public function test_delivered_or_cancelled_order_cannot_be_accepted_or_rejected(): void
    {
        $north = $this->zone('الشمال', 'north-closed');
        $manager = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery_manager', 'guard_name' => 'web']);
        $manager->assignRole('delivery_manager');

        $company = DeliveryCompany::create([
            'name' => 'شركة الشمال المغلقة',
            'zone_id' => $north->id,
            'manager_id' => $manager->id,
            'is_active' => true,
        ]);

        $order = $this->orderWithZone($north);
        $order->update([
            'delivery_company_id' => $company->id,
            'status' => Order::STATUS_DELIVERED,
        ]);

        $response = $this->actingAs($manager)->postJson(route('company.orders.reject', $order));
        $response->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame($company->id, $order->fresh()->delivery_company_id);
    }

    public function test_checkout_cascades_to_driver_when_no_company_in_zone(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $south = $this->zone('الجنوب', 'south-no-co');
        DeliveryRate::create(['customer_zone_id' => $south->id, 'vendor_zone_id' => $south->id, 'fee' => 5]);

        $driver = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery', 'guard_name' => 'web']);
        $driver->assignRole('delivery');

        DeliveryProfile::create([
            'user_id' => $driver->id,
            'type' => DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $south->id,
            'is_active' => true,
        ]);

        $customer = User::factory()->create();
        $vendor = User::factory()->create();

        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر الجنوب',
            'store_type' => 'supermarket',
            'zone_id' => $south->id,
            'is_active' => true,
        ]);

        $product = \App\Models\Product::create([
            'user_id' => $vendor->id,
            'name' => 'سلعة الجنوب',
            'price' => 20,
            'stock' => 15,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('cart.add', $product));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'customer_name' => 'زبون الجنوب',
            'customer_phone' => '0599111111',
            'delivery_zone_id' => $south->id,
            'shipping_address' => 'رفح - تل السلطان',
            'payment_method' => 'jawwal_pay',
        ]);

        $order = Order::where('customer_phone', '0599111111')->firstOrFail();
        $this->assertNull($order->delivery_company_id);
        $this->assertSame($driver->id, $order->delivery_user_id);
    }
}
