<?php

namespace App\Listeners;

use App\Events\OrderReadyForPickupEvent;
use App\Models\Order;
use App\Notifications\OrderReadyForPickupNotification;
use App\Services\DeliveryAssignment;

class DispatchReadyOrderListener
{
    public function __construct(protected DeliveryAssignment $assignment) {}

    public function handle(OrderReadyForPickupEvent $event): void
    {
        $order = $event->order->fresh(['deliveryCompany.manager', 'deliveryUser.deliveryProfile', 'vendor.vendorProfile']);

        if (! $order || $order->isPickup() || $order->status !== Order::STATUS_READY_FOR_PICKUP) {
            return;
        }

        // The reserved driver may have gone off duty while the store was preparing.
        if ($order->deliveryUser && (! $order->deliveryUser->is_active || $order->deliveryUser->deliveryProfile?->is_active === false
            || in_array($order->deliveryUser->deliveryProfile?->availability, ['break', 'offline'])
            || ($order->deliveryCompany && ! $order->deliveryCompany->is_active))) {
            $order->update(['delivery_user_id' => null, 'delivery_accepted_at' => null]);
            $order->unsetRelation('deliveryUser');
        }

        if ($order->deliveryUser) {
            $order->deliveryUser->notify(new OrderReadyForPickupNotification($order));
        } elseif ($order->delivery_company_id) {
            $this->assignment->assignDriver($order);
            $order->refresh();
        } else {
            $this->assignment->dispatch($order);

            return;
        }

        $this->assignment->notifyCompanyManager($order);
    }
}
