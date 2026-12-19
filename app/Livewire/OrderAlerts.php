<?php

namespace App\Livewire;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Renderless;
use Livewire\Component;

class OrderAlerts extends Component
{
    #[Renderless]
    public function checkOrders(): void
    {
        $user = auth()->user();
        if (! $user?->is_active) {
            return;
        }

        // Keep older notifications in the bell. A toast is only useful for recent work.
        $recent = $user->unreadNotifications()
            ->where('created_at', '>=', now()->subMinutes(2))
            ->where('data->format', 'filament')
            ->whereNotNull('data->order_id')
            ->get()
            ->toBase()
            ->keyBy(fn ($notification) => 'order-toast:'.$notification->id);

        if ($recent->isEmpty()) {
            return;
        }

        $alreadyShown = array_filter(Cache::many($recent->keys()->all()));
        $pending = $recent->except(array_keys($alreadyShown));
        if ($pending->isEmpty()) {
            return;
        }

        $orders = Order::whereKey($pending->pluck('data.order_id')->all())->get()->keyBy('id');
        $alerts = [];
        foreach ($pending->reverse() as $key => $notification) {
            $data = $notification->data;
            $order = $orders->get($data['order_id']);
            if (! $order || ! $this->isCurrent($user, $order, $data)) {
                continue;
            }

            // Claim once across tabs without marking the permanent notification as read.
            if (Cache::add($key, true, now()->addMinutes(3))) {
                $alerts[] = [
                    'id' => $notification->id,
                    'order' => $order->id,
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'url' => $data['actions'][0]['url'],
                    'ready' => $data['stage'] === 'ready',
                ];
            }
        }

        if ($alerts) {
            $this->dispatch('order-toasts', alerts: $alerts);
            $this->dispatch('databaseNotificationsSent');
            $this->dispatch('orders-updated');
        }
    }

    private function isCurrent(User $user, Order $order, array $data): bool
    {
        if ($order->isTerminal()) {
            return false;
        }

        $relevant = match ($data['panel'] ?? null) {
            'vendor' => $user->id === $order->vendor_id && $user->hasRole('vendor'),
            'company' => $order->delivery_company_id && $user->hasRole('delivery_manager') && $user->isDeliveryManager()
                && $user->deliveryProfile->is_active && $user->deliveryProfile->company?->is_active
                && $user->deliveryProfile->company_id === $order->delivery_company_id,
            'delivery' => $user->id === $order->delivery_user_id && $user->hasRole('delivery') && $user->isDeliveryDriver()
                && $user->deliveryProfile->is_active,
            default => false,
        };

        return $relevant && match ($data['stage'] ?? null) {
            'new', 'waiting' => in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_CONFIRMED, Order::STATUS_PREPARING], true),
            'ready' => in_array($order->status, [Order::STATUS_READY, Order::STATUS_ASSIGNED], true),
            default => false,
        };
    }

    public function render(): View
    {
        return view('livewire.order-alerts');
    }
}
