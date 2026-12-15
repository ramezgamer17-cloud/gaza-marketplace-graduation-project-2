<?php

namespace App\Services;

use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderAssignedToCompany;
use Illuminate\Support\Collection;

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
        $company = $this->assignCompany($order);

        if ($company) {
            $this->notifyCompanyManager($order->fresh(['deliveryCompany.manager']));
            return true;
        }

        $driver = $this->assignDriver($order);

        return $driver !== null;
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
        if ($order->delivery_user_id && ! in_array($order->delivery_user_id, $order->rejected_delivery_driver_ids ?? [], true)) {
            return $order->deliveryUser;
        }

        if (! $order->delivery_zone_id) {
            return null;
        }

        $rejectedDriverIds = $order->rejected_delivery_driver_ids ?? [];
        $activeStatuses = [
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_ASSIGNED,
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_PREPARING,
        ];

        $busy = fn (int $userId) => Order::query()
            ->where('delivery_user_id', $userId)
            ->whereIn('status', $activeStatuses)
            ->count();

        // 1. إذا كان الطلب مسنداً لشركة نشطة، نبحث أولاً بين سائقيها في نفس المنطقة
        if ($order->delivery_company_id) {
            $companyDrivers = DeliveryProfile::query()
                ->where('type', DeliveryProfile::TYPE_DRIVER)
                ->where('is_active', true)
                ->where('company_id', $order->delivery_company_id)
                ->whereNotIn('user_id', $rejectedDriverIds)
                ->with('user')
                ->get()
                ->filter(fn (DeliveryProfile $p) => $p->user !== null);

            $freeCompanyDriver = $companyDrivers
                ->filter(fn (DeliveryProfile $p) => $busy($p->user_id) === 0)
                ->first();

            if ($freeCompanyDriver) {
                $order->update([
                    'delivery_user_id' => $freeCompanyDriver->user_id,
                    'delivery_accepted_at' => null,
                ]);

                return $freeCompanyDriver->user;
            }
        }

        // 2. مندوبون مستقلون في منطقة الطلب ثم في المناطق المجاورة
        $candidateZoneIds = $this->getCandidateZones($order->delivery_zone_id);

        foreach ($candidateZoneIds as $zoneId) {
            $drivers = DeliveryProfile::query()
                ->where('type', DeliveryProfile::TYPE_DRIVER)
                ->where('is_active', true)
                ->where('zone_id', $zoneId)
                ->whereNull('company_id')
                ->whereNotIn('user_id', $rejectedDriverIds)
                ->with('user')
                ->get()
                ->filter(fn (DeliveryProfile $p) => $p->user !== null);

            if ($drivers->isEmpty()) {
                continue;
            }

            // ترتيب حسب الأقل انشغالاً
            $chosen = $drivers
                ->sortBy(fn (DeliveryProfile $p) => $busy($p->user_id))
                ->first();

            if ($chosen) {
                $order->update([
                    'delivery_user_id' => $chosen->user_id,
                    'delivery_accepted_at' => null,
                ]);

                return $chosen->user;
            }
        }

        return null;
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
