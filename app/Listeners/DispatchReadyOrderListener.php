<?php

namespace App\Listeners;

use App\Events\OrderReadyForPickupEvent;
use App\Models\DeliveryProfile;
use App\Models\Order;
use App\Notifications\OrderReadyForPickupNotification;
use App\Services\DeliveryAssignment;
use Illuminate\Support\Facades\Notification;

class DispatchReadyOrderListener
{
    public function __construct(protected DeliveryAssignment $assignment)
    {
    }

    public function handle(OrderReadyForPickupEvent $event): void
    {
        $order = $event->order->fresh(['deliveryCompany.manager', 'deliveryUser', 'vendor.vendorProfile']);

        if (! $order || $order->status !== Order::STATUS_READY_FOR_PICKUP) {
            return;
        }

        // إذا لم يكن هناك شركة أو مندوب مسند بعد، نشغّل التوزيع الذكي حسب النطاق
        if (! $order->delivery_company_id && ! $order->delivery_user_id) {
            $this->assignment->dispatch($order);
            $order->refresh();
        } elseif (! $order->delivery_user_id) {
            $this->assignment->notifyCompanyManager($order);
            if ($assigned = $this->assignment->assignDriver($order)) {
                $assigned->notify(new \App\Notifications\OrderAssignedToDriver($order));
            }
            $order->refresh();
        }

        // إشعار فوري للمندوب المسند، أو بث الإشعار للمناديب النشطين في نطاق التوصيل
        if ($order->deliveryUser) {
            $order->deliveryUser->notify(new OrderReadyForPickupNotification($order));

            return;
        }

        if ($order->delivery_zone_id) {
            $candidateZones = array_slice($this->assignment->getCandidateZones($order->delivery_zone_id), 0, 3);

            $availableDrivers = DeliveryProfile::query()
                ->where('type', DeliveryProfile::TYPE_DRIVER)
                ->where('is_active', true)
                ->whereIn('zone_id', $candidateZones)
                ->with('user')
                ->get()
                ->pluck('user')
                ->filter();

            if ($availableDrivers->isNotEmpty()) {
                Notification::send($availableDrivers, new OrderReadyForPickupNotification($order));
            }
        }
    }
}
