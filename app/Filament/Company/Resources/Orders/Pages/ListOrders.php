<?php

namespace App\Filament\Company\Resources\Orders\Pages;

use App\Filament\Company\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected $listeners = ['orders-updated' => '$refresh'];
}
