<?php

namespace App\Filament\Vendor\Resources\DeliveryOrders;

use App\Filament\Delivery\Resources\Orders\OrderResource as BaseDeliveryOrderResource;
use App\Filament\Vendor\Resources\DeliveryOrders\Pages\EditDeliveryOrder;
use App\Filament\Vendor\Resources\DeliveryOrders\Pages\ListDeliveryOrders;
use App\Models\DeliveryProfile;

class DeliveryOrderResource extends BaseDeliveryOrderResource
{
    protected static ?string $slug = 'delivery-orders';

    protected static ?string $navigationLabel = 'طلبات التوصيل كمندوب';

    protected static ?string $modelLabel = 'طلب توصيل';

    protected static ?string $pluralModelLabel = 'طلبات التوصيل كمندوب';

    protected static string|\UnitEnum|null $navigationGroup = 'التوصيل كمندوب';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user
            && $user->hasRole('delivery')
            && $user->deliveryProfile?->type === DeliveryProfile::TYPE_DRIVER
            && $user->deliveryProfile?->is_active);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryOrders::route('/'),
            'edit' => EditDeliveryOrder::route('/{record}/edit'),
        ];
    }
}
