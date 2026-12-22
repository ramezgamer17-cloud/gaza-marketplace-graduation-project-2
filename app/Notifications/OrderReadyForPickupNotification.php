<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderReadyForPickupNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $storeName = $this->order->vendor?->vendorProfile?->store_name ?? 'المتجر';

        return [
            'format' => 'filament',
            'order_id' => $this->order->id,
            'panel' => 'delivery',
            'stage' => 'ready',
            'title' => 'طلب جاهز للاستلام: '.$this->order->order_number,
            'body' => "توجّه إلى {$storeName} لاستلام الطلب وابدأ التوصيل بعد الاستلام. المبلغ ".Money::format((float) $this->order->total),
            'icon' => 'heroicon-o-cube',
            'color' => 'success',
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
