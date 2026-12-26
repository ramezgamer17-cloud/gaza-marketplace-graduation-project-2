<?php

namespace App\Services;

use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Notifications\CatalogUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryHandoffs
{
    public function region(?int $zone): ?DeliveryZone
    {
        $region = DeliveryZone::active()->find($zone);
        for ($depth = 0; $region?->parent_id && $depth < 5; $depth++) {
            $region = DeliveryZone::active()->find($region->parent_id);
        }

        return $region?->parent_id ? null : $region;
    }

    private function leg(?DeliveryZone $from, ?DeliveryZone $to): ?int
    {
        $positions = ['الشمال' => 0, 'الوسطى' => 1, 'الجنوب' => 2];
        if (! isset($positions[$from?->name], $positions[$to?->name])) {
            return null;
        }

        return $positions[$to->name] - $positions[$from->name];
    }

    public function addPoint(DeliveryProfile $driver, int $neighbor, string $name): void
    {
        $zone = $this->region($driver->zone_id);
        $next = $this->region($neighbor);
        $this->require(abs($this->leg($zone, $next) ?? 0) === 1, 'اختر منطقة مجاورة مباشرة.');
        DB::table('delivery_meeting_points')->insert([
            'driver_id' => $driver->user_id, 'zone_id' => $zone->id,
            'neighbor_id' => $next->id, 'name' => $name,
        ]);
    }

    public function offer(int $orderId, int $pointId, DeliveryProfile $sender, int $receiverId): void
    {
        DB::transaction(function () use ($orderId, $pointId, $sender, $receiverId) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $this->require($order->delivery_user_id === $sender->user_id && $order->status === Order::STATUS_SHIPPED
                && ! $order->delivery_company_id && ! $sender->company_id, 'التسليم المشترك متاح لمندوب الطلب المستقل أثناء التوصيل.');
            $point = DB::table('delivery_meeting_points')->find($pointId);
            $receiver = DeliveryProfile::drivers()->active()->whereNull('company_id')->where('user_id', $receiverId)->first();
            $from = $this->region($sender->zone_id);
            $next = $this->region($receiver?->zone_id);
            $target = $this->region($order->delivery_zone_id);
            $remaining = $this->leg($from, $target);
            $hop = $this->leg($from, $next);
            $this->require($receiver && $receiver->availability === 'available' && $receiver->user?->is_active
                && $point && abs($hop ?? 0) === 1 && $remaining && $remaining * $hop > 0
                && (($point->zone_id === $from->id && $point->neighbor_id === $next->id)
                    || ($point->neighbor_id === $from->id && $point->zone_id === $next->id)),
                'اختر مندوباً متاحاً في المنطقة التالية ونقطة التقاء بين المنطقتين.');
            $pending = $this->pending()->where('order_id', $order->id);
            $this->require(! $pending->exists(), 'يوجد طلب تسليم قيد الانتظار.');
            $allocated = DB::table('delivery_handoffs')->where('order_id', $order->id)->whereNotNull('accepted_at')->sum('share_cents');
            $amount = (int) round((float) $order->delivery_fee * 100) - $allocated;
            $receiver->user->notify(new CatalogUpdate([
                'title' => 'طلب تسليم مشترك',
                'body' => $order->order_number.' · '.$point->name,
                'url' => '/delivery',
            ]));
            DB::table('delivery_handoffs')->insert([
                'order_id' => $order->id, 'point_id' => $pointId, 'sender_id' => $sender->user_id,
                'receiver_id' => $receiverId, 'share_cents' => intdiv(max(0, $amount), abs($remaining) + 1),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function respond(int $id, DeliveryProfile $actor, bool $accept): void
    {
        DB::transaction(function () use ($id, $actor, $accept) {
            $offer = $this->pending()->find($id);
            abort_unless($offer && ($offer->receiver_id === $actor->user_id || (! $accept && $offer->sender_id === $actor->user_id)), 403);
            $order = Order::lockForUpdate()->findOrFail($offer->order_id);
            $offer = $this->pending()->lockForUpdate()->find($id);
            abort_unless($offer, 409);
            if (! $accept) {
                DB::table('delivery_handoffs')->where('id', $id)->update(['cancelled_at' => now()]);

                return;
            }

            $receiver = DeliveryProfile::lockForUpdate()->findOrFail($actor->id);
            $point = DB::table('delivery_meeting_points')->find($offer->point_id);
            $sender = DeliveryProfile::drivers()->where('user_id', $offer->sender_id)->first();
            $region = $this->region($receiver->zone_id);
            $this->require($order->status === Order::STATUS_SHIPPED && $order->delivery_user_id === $offer->sender_id
                && ! $order->delivery_company_id && ! $receiver->company_id && $receiver->is_active
                && $receiver->availability === 'available' && $receiver->user?->is_active && $region
                && $region->id !== $this->region($sender?->zone_id)?->id
                && in_array($region->id, [$point->zone_id, $point->neighbor_id], true)
                && ! Order::where('delivery_user_id', $receiver->user_id)->whereIn('status', Order::DRIVER_BUSY_STATUSES)->lockForUpdate()->first(['id']),
                'تغيّر الطلب أو توفر المندوب. ألغِ عرض التسليم وأعد المحاولة.');
            DB::table('delivery_handoffs')->where('id', $id)->update(['accepted_at' => now()]);
            $order->update(['delivery_user_id' => $receiver->user_id]);
        }, 3);
    }

    public function dailyShare(int $driverId): float
    {
        $completed = Order::where('status', Order::STATUS_DELIVERED)->whereDate('delivered_at', today());
        $shares = DB::table('delivery_handoffs')->whereNotNull('accepted_at');
        $earned = (clone $shares)->where('sender_id', $driverId)->whereIn('order_id', (clone $completed)->select('id'))->sum('share_cents');
        $finished = $completed->where('delivery_user_id', $driverId);
        $previous = $shares->whereIn('order_id', (clone $finished)->select('id'))->sum('share_cents');

        return (float) $finished->sum('delivery_fee') + ($earned - $previous) / 100;
    }

    public function pending()
    {
        return DB::table('delivery_handoffs')->whereNull('delivery_handoffs.accepted_at')->whereNull('delivery_handoffs.cancelled_at');
    }

    private function require(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['handoff' => $message]);
        }
    }
}
