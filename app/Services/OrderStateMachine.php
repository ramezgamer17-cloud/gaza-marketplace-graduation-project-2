<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderStateMachine
{
    /**
     * خريطة الانتقالات المسموحة لكل حالة في دورة حياة الطلب.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        Order::STATUS_PENDING_CONFIRMATION => [
            Order::STATUS_CONFIRMED,
            Order::STATUS_PREPARING,
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_CONFIRMED => [
            Order::STATUS_PREPARING,
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_PREPARING => [
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_READY_FOR_PICKUP => [
            Order::STATUS_ASSIGNED,
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_ASSIGNED => [
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_DELIVERY_FAILED,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_OUT_FOR_DELIVERY => [
            Order::STATUS_DELIVERED,
            Order::STATUS_DELIVERY_FAILED,
        ],
        Order::STATUS_DELIVERED => [],
        Order::STATUS_DELIVERY_FAILED => [
            Order::STATUS_ASSIGNED,
            Order::STATUS_OUT_FOR_DELIVERY,
        ],
        Order::STATUS_CANCELLED => [],
    ];

    public function canTransition(Order $order, string $toStatus, ?User $actor = null): bool
    {
        $fromStatus = $order->status;

        if ($fromStatus === $toStatus) {
            return true;
        }

        if ($actor && ! $this->actorCanTargetStatus($actor, $order, $toStatus)) {
            return false;
        }

        // الأدمن يستطيع التجاوز الإداري للحالات غير النهائية أو المعلّقة، لكن البائع والمندوب يلتزمان بالرسم البياني الصارم
        if ($actor && $actor->hasRole('admin')) {
            return array_key_exists($toStatus, Order::statusLabels());
        }

        $allowed = self::TRANSITIONS[$fromStatus] ?? [];

        return in_array($toStatus, $allowed, true);
    }

    /**
     * فصل صلاحيات البائع عن المندوب بشكل صارم.
     */
    public function actorCanTargetStatus(User $actor, Order $order, string $toStatus): bool
    {
        if ($actor->hasRole('admin')) {
            return true;
        }

        $isVendorOwner = ((int) $order->vendor_id === (int) $actor->id)
            && ($actor->hasRole('vendor') || $actor->vendorProfile()->exists());
        $isCourier = $actor->hasRole('delivery') && (int) $order->delivery_user_id === (int) $actor->id;
        $isCompanyManager = $actor->isDeliveryManager()
            && (int) $order->delivery_company_id === (int) ($actor->deliveryProfile?->company_id);

        if ($isVendorOwner && ! $isCourier) {
            // البائع لا يمكنه أبداً نقل الطلب إلى مراحل التوصيل
            return in_array($toStatus, [
                Order::STATUS_PENDING_CONFIRMATION,
                Order::STATUS_CONFIRMED,
                Order::STATUS_PREPARING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_CANCELLED,
            ], true);
        }

        if ($isCourier) {
            // المندوب يتعامل فقط مع مراحل التوصيل الفعلية (استلام/بدء التوصيل، تم التوصيل، تعذر التوصيل)
            return in_array($toStatus, [
                Order::STATUS_ASSIGNED,
                Order::STATUS_OUT_FOR_DELIVERY,
                Order::STATUS_DELIVERED,
                Order::STATUS_DELIVERY_FAILED,
            ], true);
        }

        if ($isCompanyManager) {
            return in_array($toStatus, [
                Order::STATUS_ASSIGNED,
                Order::STATUS_DELIVERY_FAILED,
            ], true);
        }

        return false;
    }

    /**
     * تنفيذ الانتقال داخل معاملة قاعدة بيانات مع إطلاق الأحداث المناسبة.
     */
    public function transition(Order $order, string $toStatus, ?User $actor = null, array $extra = []): Order
    {
        return DB::transaction(function () use ($order, $toStatus, $actor, $extra) {
            // Two tabs can submit the same action before either has seen the new status.
            $current = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($actor && ! $this->actorCanTargetStatus($actor, $current, $toStatus)) {
                throw new AuthorizationException('غير مصرح لك بتحويل الطلب إلى هذه الحالة.');
            }

            if (! $this->canTransition($current, $toStatus, $actor)) {
                throw new InvalidArgumentException("انتقال غير صالح من «{$current->status}» إلى «{$toStatus}».");
            }

            $attributes = array_merge($extra, ['status' => $toStatus]);

            if ($toStatus === Order::STATUS_DELIVERED && ! $current->delivered_at) {
                $attributes['delivered_at'] = now();
            }

            if ($toStatus === Order::STATUS_CANCELLED && ! $current->cancelled_at) {
                $attributes['cancelled_at'] = now();
            }

            $current->update($attributes);

            return $order->refresh();
        }, 3);
    }
}
