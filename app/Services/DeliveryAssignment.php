<?php

namespace App\Services;

use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\OrderAssignedToCompany;
use Illuminate\Support\Facades\DB;

class DeliveryAssignment
{
    public function dispatch(Order $order): bool
    {
        if ($order->awaitsPayment() || $order->isPickup() || $order->isTerminal()) {
            return false;
        }
        $this->routeOrder($order);
        $order->refresh();

        return (bool) ($order->delivery_company_id || $order->delivery_user_id);
    }

    public function assignCompany(Order $order): ?DeliveryCompany
    {
        $this->routeOrder($order, true);

        return $order->refresh()->deliveryCompany;
    }

    public function assignDriver(Order $order): ?User
    {
        return $this->routeOrder($order);
    }

    public function retryWaiting(?int $except = null): void
    {
        if (! DeliveryProfile::drivers()->active()->where('availability', 'available')->whereDoesntHave('user.deliveryOrders', fn ($q) => $q->whereIn('status', Order::DRIVER_BUSY_STATUSES))->exists()
            && ! DeliveryCompany::where('is_active', true)->exists()) {
            return;
        }
        Order::released()->whereNull('delivery_user_id')->whereNotNull('delivery_zone_id')
            ->where('fulfilment', '!=', 'pickup')->whereIn('status', array_diff(Order::DRIVER_BUSY_STATUSES, [Order::STATUS_SHIPPED]))
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->orderByRaw('CASE WHEN status IN (?,?) THEN 0 ELSE 1 END', [Order::STATUS_READY, Order::STATUS_ASSIGNED])
            ->oldest()->orderBy('id')->select('id')->get()->each(function ($row) {
                $this->routeOrder($row);
            });
    }

    public function offerNextOrder(int $driverId, int $releasedOrderId): void
    {
        $this->retryWaiting($releasedOrderId);
    }

    private function routeOrder(Order $order, bool $onlyCompany = false): ?User
    {
        return DB::transaction(function () use ($order, $onlyCompany) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            if ($current->awaitsPayment() || $current->isPickup() || $current->isTerminal() || ! $current->delivery_zone_id || $current->status === Order::STATUS_SHIPPED) {
                return null;
            }
            if ($current->delivery_user_id) {
                return $current->deliveryUser;
            }
            $current->loadMissing('vendor.vendorProfile');
            [$drivers,$companies] = $this->candidates($current);
            $chosen = null;
            if (! $onlyCompany) {
                // Skip obviously busy drivers in bulk, then check again under the profile lock.
                $busy = Order::whereIn('delivery_user_id', $drivers->pluck('user_id'))->whereIn('status', Order::DRIVER_BUSY_STATUSES)->pluck('delivery_user_id')->flip();
                foreach ($drivers as $candidate) {
                    if ($busy->has($candidate->user_id)) {
                        continue;
                    }
                    $locked = DeliveryProfile::lockForUpdate()->find($candidate->id);
                    if (! $locked || ! $locked->is_active || $locked->availability !== 'available'
                        || $locked->getAttributes() != $candidate->getAttributes()) {
                        continue;
                    }
                    if (Order::where('delivery_user_id', $locked->user_id)->whereIn('status', Order::DRIVER_BUSY_STATUSES)
                        ->lockForUpdate()->first(['id'])) {
                        continue;
                    }
                    $chosen = $locked;
                    break;
                }
            }
            $company = $chosen ? $chosen->company_id : $companies->first()?->id;
            $changed = $company != $current->delivery_company_id;
            $attrs = ['delivery_company_id' => $company, 'delivery_user_id' => $chosen?->user_id,
                'waiting_reason' => $chosen ? null : ($drivers->isNotEmpty() ? 'المندوبون مشغولون' : ($company ? 'لا يوجد مندوب متاح في الشركة' : 'لا توجد تغطية متاحة للمسار'))];
            if ($chosen || $changed) {
                $attrs['delivery_accepted_at'] = null;
            }
            $current->fill($attrs);
            if ($current->isDirty()) {
                $current->save();
            }
            if ($chosen) {
                $chosen->forceFill(['last_assignment_at' => now()])->saveQuietly();
            }
            if (! $onlyCompany && $changed && $company) {
                $this->notifyCompanyManager($current->fresh());
            }

            return $chosen?->user;
        }, 3);
    }

    private function distance(DeliveryProfile $driver, ?VendorProfile $shop): float
    {
        if ($shop?->latitude === null || $shop->longitude === null || $driver->base_latitude === null || $driver->base_longitude === null) {
            return INF;
        }

        // Local equirectangular approximation for ranking, never for pricing or road access.
        return hypot($driver->base_latitude - $shop->latitude, ($driver->base_longitude - $shop->longitude) * cos(deg2rad($shop->latitude)));
    }

    public function candidates(Order $order): array
    {
        $shop = $order->vendor?->vendorProfile;
        $zones = DeliveryZone::active()->pluck('parent_id', 'id')->all();
        $region = static function ($id) use ($zones) {
            for ($i = 0; $i < 5 && isset($zones[$id]); $i++) {
                $id = $zones[$id];
            }

            return array_key_exists($id, $zones) ? (int) $id : 0;
        };
        $from = $region($order->origin_zone_id ?: $shop?->zone_id ?: $order->delivery_zone_id);
        $to = $region($order->delivery_zone_id);
        if (! $from || ! $to || $order->isPickup()) {
            return [collect(), collect()];
        }
        if ($shop && ! $order->origin_zone_id && ! $shop->zone_id) {
            return [collect(), collect()];
        }
        $express = $order->fulfilment === 'express';
        $now = now('Asia/Gaza')->format('H:i');
        $companies = DeliveryCompany::where('is_active', true)->whereNotIn('id', $order->rejected_delivery_company_ids ?? [])
            ->withCount(['orders as load' => fn ($q) => $q->whereIn('status', Order::DRIVER_BUSY_STATUSES)])
            ->get()->filter(function ($company) use ($from, $to, $region, $express, $now) {
                $start = substr((string) $company->shift_start, 0, 5);
                $end = substr((string) $company->shift_end, 0, 5);
                if ($start && $end && $start !== $end && ($start < $end ? ($now < $start || $now >= $end) : ($now < $start && $now >= $end))) {
                    return false;
                }
                $origins = array_map($region, [$company->zone_id, ...($company->pickup_zones ?? [])]);

                return (in_array($from, $origins) || ($express && in_array($to, $origins)))
                    && (! $company->destinations || in_array($to, $company->destinations));
            })->sortBy(fn ($co) => [(int) ($region($co->zone_id) !== $from && ! in_array($from, $co->pickup_zones ?? [])),
                (int) ($co->id != $order->delivery_company_id), $co->load, $co->id])->keyBy('id');

        $drivers = DeliveryProfile::drivers()->active()->where('availability', 'available')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->whereNotIn('user_id', $order->rejected_delivery_driver_ids ?? [])
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies->keys()))
            ->when(! $express, fn ($q) => $q->where(fn ($zoneQuery) => $zoneQuery->whereNull('zone_id')
                ->orWhereIn('zone_id', array_filter(array_keys($zones), fn ($id) => $region($id) === $from))))
            ->get()->filter(function ($driver) use ($from, $to, $region, $express, $companies) {
                $base = $region($driver->zone_id ?: $companies->get($driver->company_id)?->zone_id);

                return ($base === $from || ($express && $base === $to))
                    && (! $driver->destinations || in_array($to, $driver->destinations));
            })->sortBy(fn ($p) => [
                (int) ($region($p->zone_id ?: $companies->get($p->company_id)?->zone_id) !== $from),
                (int) ! $p->company_id, (int) ($shop?->area_id && $p->zone_id != $shop->area_id), $this->distance($p, $shop),
                (int) ($p->company_id != $order->delivery_company_id),
                $p->last_assignment_at?->timestamp ?? 0, $p->user_id,
            ]);

        return [$drivers, $companies];
    }

    public function acceptByCompany(Order $order, DeliveryCompany $company): bool
    {
        return DB::transaction(function () use ($order, $company) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->awaitsPayment() || $order->isPickup() || $order->isTerminal() || $order->status === Order::STATUS_SHIPPED) {
                return false;
            }

            if ((int) $order->delivery_company_id !== (int) $company->id) {
                return false;
            }

            $order->update([
                'delivery_accepted_at' => now(),
                'delivery_rejection_reason' => null,
            ]);

            return true;
        }, 3);
    }

    /**
     * رفض الطلب من قبل شركة التوصيل وإعادة التوجيه والتعاقب الفوري للشركة أو المندوب التالي.
     */
    public function rejectByCompany(Order $order, DeliveryCompany $company, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($order, $company, $reason) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->awaitsPayment() || $order->isPickup() || $order->isTerminal() || $order->status === Order::STATUS_SHIPPED) {
                return false;
            }

            if ((int) $order->delivery_company_id !== (int) $company->id) {
                return false;
            }

            $rejected = $order->rejected_delivery_company_ids ?? [];
            if (! in_array($company->id, $rejected, true)) {
                $rejected[] = $company->id;
            }

            $order->update([
                'delivery_company_id' => null,
                'delivery_user_id' => null,
                'rejected_delivery_company_ids' => $rejected,
                'delivery_rejection_reason' => $reason,
                'delivery_accepted_at' => null,
            ]);

            // تعاقب فوري للبحث عن شركة أو مندوب آخر
            $this->dispatch($order->fresh());

            return true;
        }, 3);
    }

    /**
     * قبول الطلب من قبل مندوب التوصيل.
     */
    public function acceptByDriver(Order $order, User $driver): bool
    {
        return DB::transaction(function () use ($order, $driver) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->awaitsPayment() || $order->isPickup() || $order->isTerminal() || $order->status === Order::STATUS_SHIPPED) {
                return false;
            }

            if ((int) $order->delivery_user_id !== (int) $driver->id) {
                return false;
            }

            $attributes = [
                'delivery_accepted_at' => now(),
                'delivery_rejection_reason' => null,
            ];

            if ($order->status === Order::STATUS_READY_FOR_PICKUP) {
                $attributes['status'] = Order::STATUS_ASSIGNED;
            }

            $order->update($attributes);

            return true;
        }, 3);
    }

    /**
     * رفض الطلب من قبل مندوب التوصيل وإعادة التوجيه والتعاقب الفوري للمندوب التالي.
     */
    public function rejectByDriver(Order $order, User $driver, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($order, $driver, $reason) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->awaitsPayment() || $order->isPickup() || $order->isTerminal() || $order->status === Order::STATUS_SHIPPED) {
                return false;
            }

            if ((int) $order->delivery_user_id !== (int) $driver->id) {
                return false;
            }

            $rejected = $order->rejected_delivery_driver_ids ?? [];
            if (! in_array($driver->id, $rejected, true)) {
                $rejected[] = $driver->id;
            }

            $order->update([
                'delivery_user_id' => null,
                'rejected_delivery_driver_ids' => $rejected,
                'delivery_rejection_reason' => $reason,
                'delivery_accepted_at' => null,
            ]);

            // تعاقب فوري للبحث عن بديل (مندوب آخر في نفس الشركة أو مستقل)
            $this->assignDriver($order->fresh(['deliveryCompany']));

            return true;
        }, 3);
    }

    public function notifyCompanyManager(Order $order): void
    {
        $manager = $order->deliveryCompany?->manager;

        if (! $manager) {
            return;
        }

        $manager->notify(new OrderAssignedToCompany($order));
    }
}
