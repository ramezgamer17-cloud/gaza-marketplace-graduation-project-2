<?php

namespace App\Filament\Vendor\Resources\Purchases\Pages;

use App\Filament\Vendor\Resources\Purchases\VendorPurchaseResource;
use App\Services\ProcurementService;
use Filament\Resources\Pages\EditRecord;

class EditVendorPurchase extends EditRecord
{
    protected static string $resource = VendorPurchaseResource::class;

    protected function afterSave(): void
    {
        app(ProcurementService::class)->recalculateTotals($this->record);
    }
}
