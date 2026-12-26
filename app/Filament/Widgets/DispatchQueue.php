<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Services\DeliveryAssignment;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

class DispatchQueue extends Widget
{
    protected string $view = 'filament.widgets.dispatch-queue';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function retry(): void
    {
        abort_unless(self::canView(), 403);
        app(DeliveryAssignment::class)->retryWaiting();
        Notification::make()->title('اكتملت مراجعة الطلبات المنتظرة')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(self::canView(), 403);
        $orders = Order::whereIn('status', Order::DRIVER_BUSY_STATUSES)->where('fulfilment', '!=', 'pickup')
            ->where(fn ($q) => $q->whereNull('delivery_user_id')->orWhere('created_at', '<=', now()->subMinutes(30)))
            ->with(['vendor.vendorProfile.zone', 'deliveryZone', 'deliveryUser'])->oldest()->limit(25)->get();

        return compact('orders');
    }
}
