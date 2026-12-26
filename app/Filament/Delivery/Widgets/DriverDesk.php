<?php

namespace App\Filament\Delivery\Widgets;

use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Services\DeliveryHandoffs;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DriverDesk extends Widget
{
    protected string $view = 'filament.widgets.driver-desk';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 0;

    public array $settings = [];

    public const VEHICLES = ['مشي', 'دراجة هوائية', 'دراجة نارية', 'سيارة', 'مركبة نقل'];

    public const STATES = ['available' => 'متاح', 'break' => 'استراحة', 'offline' => 'خارج الدوام'];

    private function profile(): DeliveryProfile
    {
        abort_unless(auth()->user()?->is_active && auth()->user()->hasRole('delivery'), 403);

        return DeliveryProfile::active()->drivers()->where('user_id', auth()->id())->firstOrFail();
    }

    public function mount(): void
    {
        $profile = $this->profile();
        $this->settings = $profile->only('availability', 'eta_minutes', 'zone_id', 'vehicle_type', 'destinations', 'base_latitude', 'base_longitude');
        $this->settings['destinations'] ??= [];
    }

    public function save(): void
    {
        $data = $this->validate([
            'settings.base_latitude' => 'nullable|required_with:settings.base_longitude|numeric|between:-90,90',
            'settings.base_longitude' => 'nullable|required_with:settings.base_latitude|numeric|between:-180,180',
            'settings.availability' => 'required|in:available,break,offline',
            'settings.vehicle_type' => 'required|string|max:30',
            'settings.zone_id' => 'required|integer|exists:delivery_zones,id,is_active,1',
            'settings.eta_minutes' => 'required|integer|min:5|max:360',
            'settings.destinations' => 'array',
            'settings.destinations.*' => 'integer|exists:delivery_zones,id,is_active,1',
        ])['settings'];
        foreach (['base_latitude', 'base_longitude'] as $key) {
            if (blank($data[$key] ?? null)) {
                $data[$key] = null;
            }
        }
        $profile = $this->profile();
        DB::transaction(function () use ($data, $profile) {
            $locked = DeliveryProfile::lockForUpdate()->findOrFail($profile->id);
            if (Order::where('delivery_user_id', auth()->id())->whereIn('status', Order::DRIVER_BUSY_STATUSES)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['settings.zone_id' => 'أكمل طلبك الحالي قبل تغيير إعدادات العمل.']);
            }
            if (! $locked->phone_verified && $locked->availability === 'verify') {
                throw ValidationException::withMessages(['settings.availability' => 'أضف رقم الجوال وتواصل مع الإدارة أولاً.']);
            }
            $locked->update($data);
        }, 3);
        Notification::make()->title('تم حفظ إعدادات العمل')->success()->send();
    }

    public array $handoff = [];

    public array $point = [];

    public function addPoint(DeliveryHandoffs $service): void
    {
        $data = $this->validate(['point.neighbor' => 'required|integer', 'point.name' => 'required|string|max:160'])['point'];
        $service->addPoint($this->profile(), $data['neighbor'], $data['name']);
        $this->reset('point');
    }

    public function offerHandoff(DeliveryHandoffs $service): void
    {
        $data = $this->validate(['handoff.order' => 'required|integer', 'handoff.point' => 'required|integer',
            'handoff.driver' => 'required|integer'])['handoff'];
        $service->offer($data['order'], $data['point'], $this->profile(), $data['driver']);
        $this->reset('handoff');
    }

    public function respondHandoff(int $id, bool $accept, DeliveryHandoffs $service): void
    {
        $service->respond($id, $this->profile(), $accept);
    }

    protected function getViewData(): array
    {
        $profile = $this->profile();
        $order = Order::where('delivery_user_id', $profile->user_id)->whereIn('status', Order::DRIVER_BUSY_STATUSES)->oldest()->first();

        $service = app(DeliveryHandoffs::class);
        $region = $service->region($profile->zone_id);
        $points = DB::table('delivery_meeting_points')->where(fn ($q) => $q->where('zone_id', $region?->id)->orWhere('neighbor_id', $region?->id))->orderBy('name')->get();
        $offers = $service->pending()->join('orders', 'orders.id', '=', 'delivery_handoffs.order_id')
            ->join('delivery_meeting_points as point', 'point.id', '=', 'delivery_handoffs.point_id')
            ->where('orders.status', Order::STATUS_SHIPPED)->whereColumn('orders.delivery_user_id', 'delivery_handoffs.sender_id')
            ->where(fn ($q) => $q->where('sender_id', auth()->id())->orWhere('receiver_id', auth()->id()))
            ->get(['delivery_handoffs.*', 'orders.order_number', 'point.name']);
        $settled = DB::table('delivery_handoffs as leg')->join('orders as delivered', 'delivered.id', '=', 'leg.order_id')
            ->where('leg.sender_id', $profile->user_id)->whereNotNull('leg.accepted_at')
            ->where('delivered.status', Order::STATUS_DELIVERED)->latest('delivered.delivered_at')
            ->limit(15)->get(['delivered.order_number', 'leg.share_cents']);
        $drivers = DeliveryProfile::drivers()->active()->whereNull('company_id')->where('availability', 'available')
            ->whereKeyNot($profile->id)->with('user:id,name', 'zone.parent')->get();

        return ['settled' => $settled, 'points' => $points, 'offers' => $offers, 'drivers' => $drivers, 'independent' => ! $profile->company_id, 'order' => $order, 'zones' => DeliveryZone::active()->with('parent')->orderBy('sort_order')->get()];
    }
}
