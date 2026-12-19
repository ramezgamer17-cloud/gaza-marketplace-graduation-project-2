<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderAssignedToCompany extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $ready = in_array($this->order->status, [Order::STATUS_READY, Order::STATUS_ASSIGNED], true);
        $driver = $this->order->deliveryUser?->name;
        $assignment = $driver ? 'المندوب: '.$driver : 'بانتظار مندوب متفرّغ';

        return [
            'format' => 'filament',
            'order_id' => $this->order->id,
            'panel' => 'company',
            'stage' => $ready ? 'ready' : 'waiting',
            'title' => ($ready ? 'طلب جاهز للاستلام ' : 'طلب جديد لشركتك ').$this->order->order_number,
            'body' => $this->order->deliveryZone?->name.' — '.Money::format((float) $this->order->total).' — '.$assignment,
            'icon' => 'heroicon-o-truck',
            'color' => 'info',
            'actions' => [
                [
                    'name' => 'view',
                    'label' => 'إدارة الطلب',
                    'url' => '/company/orders/'.$this->order->id.'/edit',
                    'color' => 'primary',
                ],
            ],
        ];
    }
}
