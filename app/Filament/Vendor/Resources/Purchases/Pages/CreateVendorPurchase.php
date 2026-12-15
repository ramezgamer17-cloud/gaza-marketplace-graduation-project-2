<?php

namespace App\Filament\Vendor\Resources\Purchases\Pages;

use App\Filament\Vendor\Resources\Purchases\VendorPurchaseResource;
use App\Services\ProcurementService;
use Filament\Resources\Pages\CreateRecord;

class CreateVendorPurchase extends CreateRecord
{
    protected static string $resource = VendorPurchaseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['vendor_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        app(ProcurementService::class)->recalculateTotals($this->record);
    }
}
