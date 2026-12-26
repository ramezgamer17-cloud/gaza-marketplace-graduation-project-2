<?php

namespace App\Filament\Delivery\Widgets;

use App\Models\Order;
use App\Services\DeliveryHandoffs;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DriverStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $orders = Order::query()->where('delivery_user_id', auth()->id());

        $today = (clone $orders)->whereDate('created_at', today())->count();
        $onTheWay = (clone $orders)->where('status', Order::STATUS_OUT_FOR_DELIVERY)->count();
        $delivered = (clone $orders)->where('status', Order::STATUS_DELIVERED)->count();
        $pending = (clone $orders)->whereIn('status', [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_ASSIGNED])->count();

        $fees = app(DeliveryHandoffs::class)->dailyShare(auth()->id());

        return [
            Stat::make('رسوم التوصيل اليوم', Money::format($fees))
                ->description('إجمالي الرسوم قبل تسوية مستحقات الشركة')->color('success'),
            Stat::make('طلبات اليوم', (string) $today)
                ->description('جديدة: '.$pending)
                ->descriptionIcon('heroicon-m-inbox')
                ->color('info'),

            Stat::make('في الطريق', (string) $onTheWay)
                ->description('بانتظار التسليم')
                ->descriptionIcon('heroicon-m-truck')
                ->color('primary'),

            Stat::make('تم التوصيل', (string) $delivered)
                ->description('إجمالي المكتمل')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),

            Stat::make('إجمالي المسند', (string) (clone $orders)->count())
                ->description('كل الطلبات المسندة إليك')
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color('gray'),
        ];
    }
}
