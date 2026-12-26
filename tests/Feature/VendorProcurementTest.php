<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorPurchase;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\ProcurementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VendorProcurementTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_intake_updates_stock_weighted_average_cost_and_reconciles_invoice(): void
    {
        Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);
        $zone = DeliveryZone::create(['name' => 'غزة', 'slug' => 'gaza', 'sort_order' => 1]);
        DeliveryRate::create(['customer_zone_id' => $zone->id, 'vendor_zone_id' => $zone->id, 'fee' => 5]);
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر الجملة',
            'store_type' => 'grocery',
            'zone_id' => $zone->id,
            'is_active' => true,
            'is_approved' => true,
        ]);

        $category = Category::create(['name' => 'تموين', 'slug' => 'tamween', 'is_active' => true]);
        $product = Product::create([
            'user_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'أرز بسمتي',
            'price' => 25,
            'cost_price' => 10,
            'stock' => 10,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'vendor_id' => $vendor->id,
            'name' => 'شركة التوريد المتحدة',
        ]);

        $purchase = VendorPurchase::create([
            'vendor_id' => $vendor->id,
            'supplier_id' => $supplier->id,
            'status' => VendorPurchase::STATUS_ORDERED,
        ]);

        $purchase->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'ordered_quantity' => 10,
            'unit_cost' => 20,
        ]);

        $procurement = app(ProcurementService::class);
        $received = $procurement->receiveStock($purchase, [], $vendor);

        $this->assertSame(VendorPurchase::STATUS_RECEIVED, $received->status);
        $this->assertSame(20, $product->fresh()->stock);
        // Weighted average: (10*10 + 10*20) / 20 = 15.00
        $this->assertEquals(15.00, (float) $product->fresh()->cost_price);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_PURCHASE_INTAKE,
            'quantity_change' => 10,
            'balance_after' => 20,
        ]);

        $reconciled = $procurement->reconcileInvoice($received, 215.00, 'INV-9001');
        $this->assertSame(VendorPurchase::STATUS_RECONCILED, $reconciled->status);
        $this->assertEquals(15.00, (float) $reconciled->reconciliation_discrepancy);

        // Customer checkout records COGS unit_cost & sale movement
        $customer = User::factory()->create(['phone' => '0599123456', 'address' => 'غزة']);
        app(CartService::class)->add($customer, $product->fresh(), 2);
        $cart = $customer->cart()->firstOrFail();
        $orders = app(CheckoutService::class)->checkout($cart, [
            'payment_method' => 'cash_on_delivery',
            'customer_name' => $customer->name,
            'customer_phone' => '0599123456',
            'shipping_address' => 'غزة',
            'delivery_zone_id' => $zone->id,
        ]);

        $order = $orders->first();
        $this->assertEquals(15.00, (float) $order->items->first()->unit_cost);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_SALE,
            'quantity_change' => -2,
        ]);
    }
}
