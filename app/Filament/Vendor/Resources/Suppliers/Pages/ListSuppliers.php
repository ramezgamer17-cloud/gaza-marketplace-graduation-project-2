<?php

namespace App\Filament\Vendor\Resources\Suppliers\Pages;

use App\Filament\Vendor\Resources\Suppliers\SupplierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSuppliers extends ListRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('إضافة مورد')];
    }
}
