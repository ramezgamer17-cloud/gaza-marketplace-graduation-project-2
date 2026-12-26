<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

class CheckoutService
{
    /**
     * إتمام الشراء: يتحول كل بائع في السلة إلى طلب/فاتورة مستقلة.
     *
     * @param  array{customer_name: string, customer_phone: string, shipping_address: string, notes?: string|null, payment_method?: string}  $data
     * @return Collection<int, Order>
     */
    public function checkout(Cart $cart, array $data): Collection
    {
        $groups = $cart->vendorGroups();

        if ($groups->isEmpty()) {
            throw new RuntimeException('السلة فارغة.');
        }

        $customerId = $cart->user_id;
        $cartId = $cart->id;

        $customerZoneId = (int) ($data['delivery_zone_id'] ?? 0);

        $mode = $data['fulfilment'] ?? 'delivery';
        if ($mode !== 'pickup' && ! $customerZoneId) {
            throw new RuntimeException('اختر منطقة التوصيل أولًا.');
        }

        $fees = app(DeliveryFeeCalculator::class)->quote($groups, $customerZoneId, $mode);
        if ($mode === 'express' && (in_array(null, $fees, true) || ! isset($data['approved_fee']) || abs(array_sum($fees) - (float) $data['approved_fee']) > 0.001)) {
            throw new RuntimeException('تغيّر توفر التوصيل المستعجل أو سعره. راجع التكلفة أو اختر التوصيل العادي.');
        }

        $orders = DB::transaction(function () use ($groups, $data, $customerId, $cartId, $customerZoneId, $fees, $mode) {
            $snapshot = $groups->flatMap(fn ($group) => $group->items)->pluck('quantity', 'id')->sortKeys()->all();
            $locked = CartItem::where('cart_id', $cartId)->orderBy('id')->lockForUpdate()->get()->pluck('quantity', 'id')->all();
            if (! $locked || $locked != $snapshot) {
                throw new RuntimeException('تغيّرت السلة، راجع الكميات ثم حاول مجدداً.');
            }
            $orders = collect();

            foreach ($groups as $group) {
                $vendorProfile = $group->vendor->vendorProfile;
                $vendorProfile?->assertOpen();

                if ($vendorProfile && ! ($vendorProfile->is_delivery_enabled ?? true)) {
                    throw new RuntimeException("متجر «{$vendorProfile->store_name}» يعمل بوضع الكتالوج والعرض فقط حاليًا.");
                }

                $this->assertStock($group->items);

                $fee = $fees[$group->vendor->id] ?? null;

                if ($fee === null) {
                    $storeName = $group->vendor->vendorProfile?->store_name ?? $group->vendor->name;

                    throw new RuntimeException("لا يمكن التوصيل من «{$storeName}» — لم يحدد موقعه بعد أو منطقته غير مغطاة.");
                }

                $order = Order::create([
                    'user_id' => $customerId,
                    'vendor_id' => $group->vendor->id,
                    'delivery_zone_id' => $customerZoneId ?: null,
                    'origin_zone_id' => $vendorProfile?->zone_id,
                    'fulfilment' => $mode,
                    'pickup_code' => $mode === 'pickup' ? (string) random_int(1000, 9999) : null,
                    'express_fee' => $mode === 'express' ? $fee - app(DeliveryFeeCalculator::class)->fee($customerZoneId, $vendorProfile?->zone_id) : 0,
                    'status' => Order::STATUS_PENDING,
                    'payment_method' => $data['payment_method'] ?? 'jawwal_pay',
                    'payment_status' => 'unpaid',
                    'subtotal' => $group->subtotal,
                    'delivery_fee' => $fee,
                    'total' => $group->subtotal + $fee,
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'shipping_address' => $mode === 'pickup' ? 'استلام شخصي من المتجر' : $data['shipping_address'],
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($group->items as $item) {
                    $orderItem = $order->items()->create([
                        'product_id' => $item->product_id,
                        'product_name' => $item->product->name,
                        'unit_price' => $item->product->price,
                        'unit_cost' => $item->product->cost_price ?? 0,
                        'quantity' => $item->quantity,
                        'total' => $item->line_total,
                    ]);

                    if (! Product::whereKey($item->product_id)->where('is_active', true)->where('stock', '>=', $item->quantity)->decrement('stock', $item->quantity)) {
                        throw new RuntimeException('تغير المخزون، راجع كميات السلة.');
                    }

                    if (! $order->awaitsPayment()) {
                        app(ProcurementService::class)->recordSaleMovement($order, $orderItem);
                    }
                }

                if ($mode === 'express' && ! $order->awaitsPayment()) {
                    $driver = app(DeliveryAssignment::class)->assignDriver($order);
                    $profile = $driver?->deliveryProfile;
                    if (! $profile || ($profile->zone_id != $customerZoneId && $profile->zone?->parent_id != $customerZoneId && ($profile->zone_id || $profile->company?->zone_id != $customerZoneId))) {
                        throw new RuntimeException('لم يعد المندوب المستعجل متاحاً، لم يتم حجز الطلب.');
                    }
                    $order->refresh();
                }
                $orders->push($order);
            }

            CartItem::where('cart_id', $cartId)->delete();

            return $orders;
        });

        foreach ($orders as $order) {
            if (! $order->awaitsPayment()) {
                $this->releaseOrder($order);
            }
        }

        return $orders;
    }

    public function releaseOrder(Order $order): void
    {
        if ($order->awaitsPayment() || $order->isTerminal()) {
            return;
        }
        $this->notifyAboutOrders(collect([$order]));
        if (! $order->isPickup()) {
            app(DeliveryAssignment::class)->dispatch($order);
        }
    }

    /**
     * إشعار الإدارة والبائع بكل طلب جديد.
     *
     * @param  Collection<int, Order>  $orders
     */
    protected function notifyAboutOrders(Collection $orders): void
    {
        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->get();

        foreach ($orders as $order) {
            Notification::send(
                $admins->except($order->vendor_id),
                new NewOrderNotification($order)
            );

            if ($order->vendor) {
                $order->vendor->notify(new NewOrderNotification($order));
            }
        }
    }

    /**
     * @param  Collection<int, CartItem>  $items
     */
    protected function assertStock(Collection $items): void
    {
        foreach ($items as $item) {
            $product = $item->product;

            if (! $product || ! $product->is_active) {
                throw new RuntimeException("المنتج «{$product?->name}» لم يعد متاحًا.");
            }

            if ($product->stock < $item->quantity) {
                throw new RuntimeException("الكمية المطلوبة من «{$product->name}» غير متوفرة (المتاح: {$product->stock}).");
            }
        }
    }
}
