<?php

namespace App\Filament\Vendor\Resources\DeliveryOrders\Pages;

use App\Filament\Vendor\Resources\DeliveryOrders\DeliveryOrderResource;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryOrders extends ListRecords
{
    protected static string $resource = DeliveryOrderResource::class;
}
