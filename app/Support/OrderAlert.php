<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;

class OrderAlert
{
    public static function isCurrent(User $user, Order $order, array $data): bool
    {
        if (! $user->is_active || $order->isTerminal()) {
            return false;
        }

        $relevant = match ($data['panel'] ?? null) {
            'vendor' => $user->id === $order->vendor_id && $user->hasRole('vendor'),
            'company' => $order->delivery_company_id && $user->hasRole('delivery_manager') && $user->isDeliveryManager()
                && $user->deliveryProfile->is_active && $user->deliveryProfile->company?->is_active
                && $user->deliveryProfile->company->manager_id === $user->id
                && $user->deliveryProfile->company_id === $order->delivery_company_id,
            'delivery' => $user->id === $order->delivery_user_id && $user->hasRole('delivery') && $user->isDeliveryDriver()
                && $user->deliveryProfile->is_active,
            default => false,
        };

        return $relevant && match ($data['stage'] ?? null) {
            'new', 'waiting' => in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_CONFIRMED, Order::STATUS_PREPARING], true),
            'ready' => in_array($order->status, [Order::STATUS_READY, Order::STATUS_ASSIGNED], true),
            default => false,
        };
    }
}
