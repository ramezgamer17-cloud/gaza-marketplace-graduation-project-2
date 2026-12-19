<?php

namespace App\Services;

use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderAssignedToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DeliveryAssignment
{
    /**
     * إسناد الطلب لشركة توصيل أو مندوب مستقل وفق منطق الأولويات والتعاقب (Priority Cascading).
     * 1. شركة توصيل نشطة في نفس منطقة التوصيل (الأقل طلبات نشطة).
     * 2. مندوب مستقل نشط ومتفرغ في نفس منطقة التوصيل.
     * 3. التعاقب للمناطق المجاورة/المحيطة (شركات ثم مندوبون مستقلون).
     */
    public function dispatch(Order $order): bool
    {
        if ($order->isTerminal()) {
            return false;
        }

        $previousCompany = $order->delivery_company_id;
        $company = $this->assignCompany($order);
        $driver = $this->assignDriver($order);
        $order->refresh();

        if ($company && $previousCompany !== $company->id) {
            $this->notifyCompanyManager($order);
        }

        return $company !== null || $driver !== null;
    }

    /**
     * إسناد الطلب لشركة التوصيل المطابقة لمنطقة التوصيل أو المناطق المجاورة،
     * مع تجنب الشركات التي سبق لها رفض الطلب.
     */
    public function assignCompany(Order $order): ?DeliveryCompany
    {
        if ($order->delivery_company_id && ! in_array($order->delivery_company_id, $order->rejected_delivery_company_ids ?? [], true)) {
            return $order->deliveryCompany;
        }

        if (! $order->delivery_zone_id) {
            return null;
        }

        $rejectedIds = $order->rejected_delivery_company_ids ?? [];
        $candidateZoneIds = $this->getCandidateZones($order->delivery_zone_id);

        foreach ($candidateZoneIds as $zoneId) {
            $companies = DeliveryCompany::query()
                ->where('is_active', true)
                ->where('zone_id', $zoneId)
                ->whereNotIn('id', $rejectedIds)
                ->get();

            if ($companies->isEmpty()) {
                continue;
            }

            $company = $companies
                ->sortBy(fn (DeliveryCompany $c) => $c->orders()
                    ->whereNotIn('status', [Order::STATUS_DELIVERED, Order::STATUS_DELIVERY_FAILED, Order::STATUS_CANCELLED])
                    ->count())
                ->first();

            if ($company) {
                $order->update([
                    'delivery_company_id' => $company->id,
                    'delivery_accepted_at' => null,
                ]);

                return $company;
            }
        }

        return null;
    }

    /**
     * إسناد الطلب تلقائيًا لمندوب متفرّغ:
     * إذا كان الطلب مسنداً لشركة: يفضل مندوبو الشركة المتفرغون أولاً.
     * إذا لم يكن لدى شركة أو لا يوجد مندوب شركة: يبحث عن مندوب مستقل في نفس المنطقة،
     * ثم يتعاقب إلى المناطق المجاورة مع تجنب المندوبين الذين رفضوا الطلب.
     */
    public function assignDriver(Order $order): ?User
    {
        return DB::transaction(function () use ($order) {
            $current = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($current->isTerminal() || ! $current->delivery_zone_id) {
                return null;
            }

            if ($current->delivery_user_id) {
                return $current->deliveryUser;
            }

            $profiles = DeliveryProfile::query()->drivers()->active()
                ->whereHas('user', fn ($query) => $query->where('is_active', true))
                ->whereNotIn('user_id', $current->rejected_delivery_driver_ids ?? [])
                ->orderBy('user_id');

            if ($current->delivery_company_id) {
                $company = (clone $profiles)->where('company_id', $current->delivery_company_id)
                    ->whereHas('company', fn ($query) => $query->where('is_active', true));
                if ($driver = $this->claimFreeDriver($company, $current)) {
                    return $driver;
                }
            }

            foreach ($this->getCandidateZones($current->delivery_zone_id) as $zone) {
                $independent = (clone $profiles)->whereNull('company_id')->where('zone_id', $zone);
                if ($driver = $this->claimFreeDriver($independent, $current)) {
                    return $driver;
                }
            }

            return null;
        }, 3);
    }

    private function claimFreeDriver(Builder $profiles, Order $order): ?User
    {
        // Serialize reservations, then check current orders under the same lock.
        foreach ($profiles->lockForUpdate()->get() as $profile) {
            if (Order::query()->where('delivery_user_id', $profile->user_id)
                ->whereIn('status', Order::DRIVER_BUSY_STATUSES)->lockForUpdate()->first(['id'])) {
                continue;
            }

            $order->update(['delivery_user_id' => $profile->user_id, 'delivery_accepted_at' => null]);

            return $profile->user;
        }

        return null;
    }

    public function offerNextOrder(int $driverId, int $releasedOrderId): void
    {
        $driver = DeliveryProfile::query()->drivers()->active()->where('user_id', $driverId)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->whereDoesntHave('user.deliveryOrders', fn ($query) => $query->whereIn('status', Order::DRIVER_BUSY_STATUSES))
            ->first();
        if (! $driver) {
            return;
        }

        $waiting = Order::query()
            ->whereKeyNot($releasedOrderId)
            ->whereNull('delivery_user_id')
            ->whereNotNull('delivery_zone_id')
            ->whereIn('status', [Order::STATUS_READY, Order::STATUS_ASSIGNED, Order::STATUS_PREPARING, Order::STATUS_CONFIRMED, Order::STATUS_PENDING])
            ->when($driver->company_id, fn ($query, $id) => $query->where('delivery_company_id', $id))
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 WHEN status = ? THEN 1 ELSE 2 END', [
                Order::STATUS_READY, Order::STATUS_ASSIGNED, Order::STATUS_PREPARING,
            ])->oldest()->orderBy('id');

        foreach ($waiting->cursor() as $candidate) {
            if (in_array($driverId, $candidate->rejected_delivery_driver_ids ?? [], true)) {
                continue;
            }

            if ($this->assignDriver($candidate)?->id === $driverId) {
                break;
            }
        }
    }

    /**
     * قبول الطلب من قبل شركة التوصيل.
     */
    public function acceptByCompany(Order $order, DeliveryCompany $company): bool
    {
        if ($order->isTerminal()) {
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
    }

    /**
     * رفض الطلب من قبل شركة التوصيل وإعادة التوجيه والتعاقب الفوري للشركة أو المندوب التالي.
     */
    public function rejectByCompany(Order $order, DeliveryCompany $company, ?string $reason = null): bool
    {
        if ($order->isTerminal()) {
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
    }

    /**
     * قبول الطلب من قبل مندوب التوصيل.
     */
    public function acceptByDriver(Order $order, User $driver): bool
    {
        if ($order->isTerminal()) {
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
    }

    /**
     * رفض الطلب من قبل مندوب التوصيل وإعادة التوجيه والتعاقب الفوري للمندوب التالي.
     */
    public function rejectByDriver(Order $order, User $driver, ?string $reason = null): bool
    {
        if ($order->isTerminal()) {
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
    }

    /**
     * استخراج قائمة المناطق المرشحة حسب الأقرب والمجاور:
     * 1. المنطقة الأساسية للطلب.
     * 2. المناطق الشقيقة (نفس المنطقة الإدارية / نفس parent_id).
     * 3. المناطق المتصلة بتعرفة توصيل (DeliveryRate) أو الأبناء والأب.
     * 4. سائر المناطق النشطة.
     *
     * @return array<int>
     */
    public function getCandidateZones(int $primaryZoneId): array
    {
        $zones = [$primaryZoneId];

        $primaryZone = DeliveryZone::find($primaryZoneId);

        if (! $primaryZone) {
            return $zones;
        }

        // المناطق الشقيقة (الأحياء التابعة لنفس المحافظة أو المحافظات)
        if ($primaryZone->parent_id) {
            $siblingIds = DeliveryZone::query()
                ->where('parent_id', $primaryZone->parent_id)
                ->where('id', '!=', $primaryZoneId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->pluck('id')
                ->all();

            $zones = array_merge($zones, $siblingIds);

            // إضافة المنطقة الأب فقط إذا كانت نشطة
            if ($primaryZone->parent && $primaryZone->parent->is_active) {
                $zones[] = $primaryZone->parent_id;
            }
        } else {
            // إذا كانت منطقة رئيسية، ضم أحياءها التابعة
            $childIds = DeliveryZone::query()
                ->where('parent_id', $primaryZoneId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->pluck('id')
                ->all();

            $zones = array_merge($zones, $childIds);
        }

        // المناطق التي لها أسعار توصيل مسجلة مع هذه المنطقة مرتبة حسب الأرخص (المناطق النشطة فقط)
        $connectedZoneIds = DeliveryRate::query()
            ->where('customer_zone_id', $primaryZoneId)
            ->whereHas('vendorZone', fn ($q) => $q->where('is_active', true))
            ->orderBy('fee')
            ->pluck('vendor_zone_id')
            ->all();

        $zones = array_merge($zones, $connectedZoneIds);

        // إضافة باقي المناطق النشطة
        $otherZoneIds = DeliveryZone::query()
            ->where('is_active', true)
            ->whereNotIn('id', $zones)
            ->orderBy('sort_order')
            ->pluck('id')
            ->all();

        $zones = array_merge($zones, $otherZoneIds);

        return array_values(array_unique(array_filter($zones)));
    }

    /**
     * إشعار مدير الشركة بالطلب المُسند.
     */
    public function notifyCompanyManager(Order $order): void
    {
        $manager = $order->deliveryCompany?->manager;

        if (! $manager) {
            return;
        }

        $manager->notify(new OrderAssignedToCompany($order));
    }
}
