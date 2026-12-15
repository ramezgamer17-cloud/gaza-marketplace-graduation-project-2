<?php

namespace App\Filament\Vendor\Resources\Orders\Pages;

use App\Events\OrderReadyForPickupEvent;
use App\Filament\Vendor\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\OrderStateMachine;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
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

            if (! $machine->actorCanTargetStatus(auth()->user(), $record, $data['status'])) {
                $data['status'] = $record->status;
            }
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Order $record */
        $record = $this->record;

        if ($record->wasChanged('status') && $record->status === Order::STATUS_READY_FOR_PICKUP) {
            OrderReadyForPickupEvent::dispatch($record->fresh());
        }
    }
}
