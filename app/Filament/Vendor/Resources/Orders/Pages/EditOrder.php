<?php

namespace App\Filament\Vendor\Resources\Orders\Pages;

use App\Filament\Vendor\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Fulfilment;
use App\Services\OrderStateMachine;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditOrder extends EditRecord
{
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(Fulfilment::class)->savePanel($record, $data, auth()->user(), 'vendor');
    }

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Order $record */
        $record = $this->record;

        if (isset($data['status']) && $data['status'] !== $record->status) {
            $machine = app(OrderStateMachine::class);

            if (! $machine->canTransition($record, $data['status'], auth()->user())) {
                $data['status'] = $record->status;
            }
        }

        return $data;
    }
}
