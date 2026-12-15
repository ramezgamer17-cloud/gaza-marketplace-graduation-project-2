<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorPurchase;
use App\Models\VendorPurchaseItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProcurementService
{
    public function recalculateTotals(VendorPurchase $purchase): VendorPurchase
    {
        $purchase->loadMissing('items');

        $subtotal = (float) $purchase->items->sum('line_total');
        $extra = (float) $purchase->tax_amount + (float) $purchase->shipping_cost - (float) $purchase->discount_amount;
        $total = max(0.0, round($subtotal + $extra, 2));

        $totalUnits = (int) $purchase->items->sum('ordered_quantity');
        $overheadPerUnit = ($totalUnits > 0 && $extra > 0) ? ($extra / $totalUnits) : 0.0;

        foreach ($purchase->items as $item) {
            $item->update([
                'landed_unit_cost' => round((float) $item->unit_cost + $overheadPerUnit, 2),
            ]);
        }

        $purchase->update([
            'subtotal' => round($subtotal, 2),
            'total_cost' => $total,
        ]);

        return $purchase->fresh('items');
    }

    /**
     * استلام البضاعة وتحديث المخزون ومتوسط التكلفة المرجح (Weighted Average Cost).
     *
     * @param  array<int, int>  $receivedQuantities  [purchase_item_id => delta_quantity]
     */
    public function receiveStock(VendorPurchase $purchase, array $receivedQuantities = [], ?User $actor = null): VendorPurchase
    {
        if (in_array($purchase->status, [VendorPurchase::STATUS_CANCELLED, VendorPurchase::STATUS_RECONCILED], true)) {
            throw new InvalidArgumentException('لا يمكن استلام مخزون لفاتورة ملغاة أو مطابقة.');
        }

        return DB::transaction(function () use ($purchase, $receivedQuantities, $actor): VendorPurchase {
            $purchase = $this->recalculateTotals($purchase);
            $purchase->load('items');

            foreach ($purchase->items as $item) {
                $remaining = max(0, $item->ordered_quantity - $item->received_quantity);
                if ($remaining === 0) {
                    continue;
                }

                $delta = array_key_exists($item->id, $receivedQuantities)
                    ? max(0, min($remaining, (int) $receivedQuantities[$item->id]))
                    : $remaining;

                if ($delta === 0) {
                    continue;
                }

                $item->increment('received_quantity', $delta);

                if ($item->product_id) {
                    /** @var Product|null $product */
                    $product = Product::query()->lockForUpdate()->find($item->product_id);

                    if ($product) {
                        $currentStock = max(0, (int) $product->stock);
                        $currentCost = (float) ($product->cost_price ?? 0);
                        $landedCost = (float) ($item->landed_unit_cost > 0 ? $item->landed_unit_cost : $item->unit_cost);
                        $newStock = $currentStock + $delta;

                        $weightedCost = $newStock > 0
                            ? round((($currentStock * $currentCost) + ($delta * $landedCost)) / $newStock, 2)
                            : $landedCost;

                        $product->update([
                            'stock' => $newStock,
                            'cost_price' => $weightedCost,
                        ]);

                        InventoryMovement::create([
                            'vendor_id' => $purchase->vendor_id,
                            'product_id' => $product->id,
                            'type' => InventoryMovement::TYPE_PURCHASE_INTAKE,
                            'quantity_change' => $delta,
                            'balance_after' => $newStock,
                            'unit_cost' => $landedCost,
                            'total_cost' => round($delta * $landedCost, 2),
                            'reference_type' => VendorPurchase::class,
                            'reference_id' => $purchase->id,
                            'notes' => 'استلام فاتورة مشتريات #' . $purchase->purchase_number,
                            'created_by' => $actor?->id,
                        ]);
                    }
                }
            }

            $purchase->refresh();
            $allReceived = $purchase->items->every(
                fn (VendorPurchaseItem $i) => $i->received_quantity >= $i->ordered_quantity
            );

            $purchase->update([
                'status' => $allReceived ? VendorPurchase::STATUS_RECEIVED : VendorPurchase::STATUS_PARTIALLY_RECEIVED,
                'received_at' => now(),
            ]);

            return $purchase->fresh(['items', 'supplier']);
        });
    }

    public function reconcileInvoice(VendorPurchase $purchase, float $invoicedTotal, ?string $invoiceNumber = null): VendorPurchase
    {
        $purchase = $this->recalculateTotals($purchase);
        $discrepancy = round($invoicedTotal - (float) $purchase->total_cost, 2);

        $purchase->update([
            'invoiced_total' => round($invoicedTotal, 2),
            'supplier_invoice_number' => $invoiceNumber ?? $purchase->supplier_invoice_number,
            'reconciliation_discrepancy' => $discrepancy,
            'status' => VendorPurchase::STATUS_RECONCILED,
            'reconciled_at' => now(),
        ]);

        return $purchase->fresh();
    }

    public function recordSaleMovement(Order $order, OrderItem $item, ?User $actor = null): void
    {
        if (! $item->product_id) {
            return;
        }

        $product = Product::find($item->product_id);
        if (! $product) {
            return;
        }

        $unitCost = (float) ($item->unit_cost ?? $product->cost_price ?? 0);

        InventoryMovement::create([
            'vendor_id' => $order->vendor_id,
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_SALE,
            'quantity_change' => -abs((int) $item->quantity),
            'balance_after' => (int) $product->stock,
            'unit_cost' => $unitCost,
            'total_cost' => round(abs((int) $item->quantity) * $unitCost, 2),
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'notes' => 'خصم مبيعات طلب #' . $order->order_number,
            'created_by' => $actor?->id ?? $order->user_id,
        ]);
    }
}
