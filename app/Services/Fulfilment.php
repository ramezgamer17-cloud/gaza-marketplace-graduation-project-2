<?php

namespace App\Services;

use App\Models\DeliveryProfile;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class Fulfilment
{
    public function collect(Order $order, User $vendor, string $code): Order
    {
        return DB::transaction(function () use ($order, $vendor, $code) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($vendor->id === $current->vendor_id && $vendor->hasRole('vendor') && $vendor->is_active, 403);
            $key = 'pickup-attempts:'.$current->id;
            if (! $current->isPickup() || $current->status !== Order::STATUS_READY || ! $current->pickup_code
                || ($current->payment_method !== 'cash_on_delivery' && $current->payment_status !== 'paid')) {
                throw ValidationException::withMessages(['code' => 'تحقق من جاهزية الطلب وحالة الدفع.']);
            }
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages(['code' => 'حاول بعد عشر دقائق.']);
            }
            if (! hash_equals($current->pickup_code, $code)) {
                RateLimiter::hit($key, 600);
                throw ValidationException::withMessages(['code' => 'رمز الاستلام غير صحيح.']);
            }
            $current->update(['status' => Order::STATUS_DELIVERED, 'pickup_code' => null, 'delivered_at' => now(),
                'customer_confirmed_at' => now(), 'payment_status' => 'paid']);

            return $current;
        }, 3);
    }

    public function savePanel(Order $record, array $data, User $actor, string $panel): Order
    {
        return DB::transaction(function () use ($record, $data, $actor, $panel) {
            $order = Order::lockForUpdate()->findOrFail($record->id);
            abort_unless(match ($panel) {
                'vendor' => $order->vendor_id === $actor->id,
                'company' => $actor->isDeliveryManager() && $order->delivery_company_id && $order->delivery_company_id === $actor->deliveryProfile->company_id,
                'delivery' => $order->delivery_user_id === $actor->id,
                'admin' => $actor->hasRole('admin'),
            }, 403);
            if ($order->status !== $record->status || $order->delivery_user_id !== $record->delivery_user_id) {
                throw ValidationException::withMessages(['status' => 'تم تحديث الطلب، أعد فتحه.']);
            }
            if (! in_array($panel, ['company', 'admin'])) {
                unset($data['delivery_user_id']);
            }
            if ($panel !== 'admin') {
                unset($data['delivery_company_id']);
            }
            $order->fill($data);
            if ($order->isDirty('status') && $record->isTerminal() && in_array($order->status, Order::DRIVER_BUSY_STATUSES, true) && $order->delivery_user_id) {
                DeliveryProfile::where('user_id', $order->delivery_user_id)->lockForUpdate()->first();
                if (Order::whereKeyNot($order->id)->where('delivery_user_id', $order->delivery_user_id)->whereIn('status', Order::DRIVER_BUSY_STATUSES)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['status' => 'المندوب مشغول بطلب آخر.']);
                }
            }
            if ($order->isDirty(['delivery_user_id', 'delivery_company_id'])) {
                $invalid = fn () => throw ValidationException::withMessages(['delivery_user_id' => 'المندوب مشغول أو خارج التغطية، أو الطلب غير قابل للإسناد.']);
                if ($order->isPickup() || $record->isTerminal() || $record->status === Order::STATUS_SHIPPED) {
                    $invalid();
                }
                if ($order->delivery_user_id) {
                    DeliveryProfile::where('user_id', $order->delivery_user_id)->lockForUpdate()->first();
                }
                [$drivers,$companies] = app(DeliveryAssignment::class)->candidates($order);
                if ($order->delivery_company_id && ! $companies->has($order->delivery_company_id)) {
                    $invalid();
                }
                if ($order->delivery_user_id) {
                    $driver = $drivers->firstWhere('user_id', $order->delivery_user_id);
                    if (! $driver || $driver->company_id != $order->delivery_company_id ||
                        Order::whereKeyNot($order->id)->where('delivery_user_id', $driver->user_id)->whereIn('status', Order::DRIVER_BUSY_STATUSES)->lockForUpdate()->first()) {
                        $invalid();
                    }
                    $driver->forceFill(['last_assignment_at' => now()])->saveQuietly();
                }
                $order->delivery_accepted_at = null;
                $order->waiting_reason = $order->delivery_user_id ? null : 'بانتظار إعادة الإسناد';
            }
            if ($order->isDirty('status') && ! app(OrderStateMachine::class)->canTransition($record, $order->status, $actor)) {
                throw ValidationException::withMessages(['status' => 'انتقال غير مسموح.']);
            }
            $order->save();
            if ($order->wasChanged('delivery_company_id') && $order->delivery_company_id) {
                app(DeliveryAssignment::class)->notifyCompanyManager($order->fresh());
            }

            return $order;
        }, 3);
    }
}
