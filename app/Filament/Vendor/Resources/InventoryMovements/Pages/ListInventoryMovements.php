<?php

namespace App\Filament\Vendor\Resources\InventoryMovements\Pages;

use App\Filament\Vendor\Resources\InventoryMovements\InventoryMovementResource;
use Filament\Resources\Pages\ListRecords;

class ListInventoryMovements extends ListRecords
{
    protected static string $resource = InventoryMovementResource::class;
}
