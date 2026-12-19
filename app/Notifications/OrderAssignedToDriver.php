<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderAssignedToDriver extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        if (in_array($this->order->status, [Order::STATUS_READY, Order::STATUS_ASSIGNED], true)) {
            return (new OrderReadyForPickupNotification($this->order))->toDatabase($notifiable);
        }

        $store = $this->order->vendor?->vendorProfile?->store_name ?? 'المتجر';

        return [
            'format' => 'filament',
            'order_id' => $this->order->id,
            'panel' => 'delivery',
            'stage' => 'waiting',
            'title' => 'طلب جديد بانتظارك: '.$this->order->order_number,
            'body' => "انتظر حتى يجهّز {$store} الطلب. سنُشعرك عندما يحين وقت الاستلام.",
            'icon' => 'heroicon-o-truck',
            'color' => 'info',
            'actions' => [
                [
                    'name' => 'view',
                    'label' => 'عرض الطلب',
                    'url' => '/delivery/orders/'.$this->order->id.'/edit',
                    'color' => 'primary',
                ],
            ],
        ];
    }
}
