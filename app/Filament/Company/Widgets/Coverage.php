<?php

namespace App\Filament\Company\Widgets;

use App\Models\DeliveryCompany;
use App\Models\DeliveryZone;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

class Coverage extends Widget
{
    protected string $view = 'filament.widgets.coverage';

    protected int|string|array $columnSpan = 'full';

    public array $settings = [];

    private function company(): DeliveryCompany
    {
        $user = auth()->user();
        abort_unless($user?->is_active && $user->isDeliveryManager() && $user->deliveryProfile->is_active, 403);

        return DeliveryCompany::where('is_active', true)->where('manager_id', $user->id)->findOrFail($user->deliveryProfile->company_id);
    }

    public function mount(): void
    {
        $co = $this->company();
        $this->settings = ['pickup_zones' => $co->pickup_zones ?? [], 'destinations' => $co->destinations ?? [],
            'shift_start' => substr((string) $co->shift_start, 0, 5), 'shift_end' => substr((string) $co->shift_end, 0, 5)];
    }

    public function save(): void
    {
        $fields = $this->validate([
            'settings.pickup_zones' => 'array', 'settings.destinations' => 'array',
            'settings.pickup_zones.*' => 'integer|exists:delivery_zones,id,is_active,1',
            'settings.destinations.*' => 'integer|exists:delivery_zones,id,is_active,1',
            'settings.shift_start' => 'nullable|required_with:settings.shift_end|date_format:H:i',
            'settings.shift_end' => 'nullable|required_with:settings.shift_start|date_format:H:i',
        ])['settings'];
        $fields['shift_start'] = $fields['shift_start'] ?: null;
        $fields['shift_end'] = $fields['shift_end'] ?: null;
        $this->company()->update($fields);
        Notification::make()->title('تم تحديث التغطية')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['company' => $this->company(), 'zones' => DeliveryZone::regions()->get()];
    }
}
