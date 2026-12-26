<?php

namespace App\Filament\Company\Resources\Orders\Pages;

use App\Filament\Company\Resources\Orders\OrderResource;
use App\Services\Fulfilment;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditOrder extends EditRecord
{
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(Fulfilment::class)->savePanel($record, $data, auth()->user(), 'company');
    }

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
