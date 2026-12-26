<?php

namespace App\Services;

use App\Models\DeliveryRate;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

class DeliveryFeeCalculator
{
    /**
     * سعر التوصيل بين منطقة الزبون ومنطقة المتجر.
     * يعيد null إذا لم تكن هناك منطقة مسجّلة أو سعر معرّف.
     */
    public function quote(Collection $groups, ?int $zone, string $mode): array
    {
        if ($mode === 'pickup') {
            return $groups->mapWithKeys(fn ($g) => [$g->vendor->id => 0])->all();
        }
        $fees = $this->feesForGroups($groups, $zone);
        if ($mode !== 'express') {
            return $fees;
        }
        foreach ($groups as $group) {
            $id = $group->vendor->id;
            $origin = $group->vendor->vendorProfile?->zone_id;
            $extra = $this->fee($origin, $zone);
            if ($origin == $zone || ! $extra || ! isset($fees[$id])) {
                $fees[$id] = null;

                continue;
            }
            $probe = new Order(['vendor_id' => $id, 'delivery_zone_id' => $zone, 'origin_zone_id' => $origin, 'fulfilment' => 'express']);
            [$drivers] = app(DeliveryAssignment::class)->candidates($probe);
            $busy = Order::whereIn('status', Order::DRIVER_BUSY_STATUSES)->whereIn('delivery_user_id', $drivers->pluck('user_id'))->pluck('delivery_user_id');
            $free = $drivers->reject(fn ($d) => $busy->contains($d->user_id))->first();
            $fees[$id] = $free && ($free->zone_id == $zone || $free->zone?->parent_id == $zone || (! $free->zone_id && $free->company?->zone_id == $zone)) ? $fees[$id] + $extra : null;
        }

        return $fees;
    }

    public function fee(?int $customerZoneId, ?int $vendorZoneId): ?float
    {
        if (! $customerZoneId || ! $vendorZoneId) {
            return null;
        }

        $rate = DeliveryRate::query()
            ->where('customer_zone_id', $customerZoneId)
            ->where('vendor_zone_id', $vendorZoneId)
            ->first();

        return $rate ? (float) $rate->fee : null;
    }

    /**
     * سعر التوصيل لكل متجر في السلة.
     *
     * @param  Collection<int, object{vendor: User, items: Collection, subtotal: float}>  $groups
     * @return array<int, float|null> مفتاحها معرّف البائع
     */
    public function feesForGroups(Collection $groups, ?int $customerZoneId): array
    {
        $fees = [];

        foreach ($groups as $group) {
            $vendorZoneId = $group->vendor->vendorProfile?->zone_id;

            $fees[$group->vendor->id] = $this->fee($customerZoneId, $vendorZoneId);
        }

        $sameZoneVendors = $groups->filter(fn ($group) => $group->vendor->vendorProfile?->zone_id == $customerZoneId
            && ($fees[$group->vendor->id] ?? null) === 5.0
        );
        if ($sameZoneVendors->count() > 1) {
            foreach ($sameZoneVendors as $group) {
                $fees[$group->vendor->id] = 3.0;
            }
        }

        return $fees;
    }

    /**
     * إجمالي التوصيل (يتجاهل القيم غير المتاحة).
     *
     * @param  array<int, float|null>  $fees
     */
    public function total(array $fees): float
    {
        return (float) collect($fees)->filter(fn ($fee) => $fee !== null)->sum();
    }
}
