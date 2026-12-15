<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Services\OrderStateMachine;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) ($user->is_active ?? true);
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ((int) $order->user_id === (int) $user->id) {
            return true;
        }

        if ($user->hasRole('vendor') && (int) $order->vendor_id === (int) $user->id) {
            return true;
        }

        if ($user->hasRole('delivery') && (int) $order->delivery_user_id === (int) $user->id) {
            return true;
        }

        if ($user->isDeliveryManager() && (int) $order->delivery_company_id === (int) ($user->deliveryProfile?->company_id)) {
            return true;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('vendor') && (int) $order->vendor_id === (int) $user->id) {
            return true;
        }

        if ($user->hasRole('delivery') && (int) $order->delivery_user_id === (int) $user->id) {
            return true;
        }

        if ($user->isDeliveryManager() && (int) $order->delivery_company_id === (int) ($user->deliveryProfile?->company_id)) {
            return true;
        }

        return false;
    }

    public function delete(User $user, Order $order): bool
    {
        return $user->hasRole('admin');
    }

    public function transitionStatus(User $user, Order $order, string $toStatus): bool
    {
        return app(OrderStateMachine::class)->canTransition($order, $toStatus, $user);
    }
}
