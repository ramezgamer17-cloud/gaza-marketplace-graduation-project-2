<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderReadyForPickupNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $storeName = $this->order->vendor?->vendorProfile?->store_name ?? 'المتجر';

        return [
            'title' => 'طلب جاهز للاستلام: '.$this->order->order_number,
            'body' => "من {$storeName} إلى {$this->order->shipping_address} — ".Money::format((float) $this->order->total),
            'icon' => 'heroicon-o-cube',
            'color' => 'success',
            'order_id' => $this->order->id,
            'actions' => [
                [
                    'name' => 'view',
                    'label' => 'استلام وتوصيل الطلب',
                    'url' => '/delivery/orders/'.$this->order->id.'/edit',
                    'color' => 'primary',
                ],
            ],
        ];
    }
}
