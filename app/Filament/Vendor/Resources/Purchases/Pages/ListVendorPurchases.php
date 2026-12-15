<?php

namespace App\Filament\Vendor\Resources\Purchases\Pages;

use App\Filament\Vendor\Resources\Purchases\VendorPurchaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVendorPurchases extends ListRecords
{
    protected static string $resource = VendorPurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('فاتورة مشتريات جديدة')];
    }
}
