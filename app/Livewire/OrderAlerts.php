<?php

namespace App\Livewire;

use App\Models\Order;
use App\Support\OrderAlert;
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
            ->where(fn ($q) => $q->whereNotNull('data->catalog_id')
                ->orWhere(fn ($orders) => $orders->where('data->format', 'filament')->whereNotNull('data->order_id')))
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
            if (isset($data['catalog_id'])) {
                if (Cache::add($key, true, now()->addMinutes(3))) {
                    $alerts[] = ['id' => $notification->id, 'order' => 'catalog-'.$data['catalog_id'],
                        'title' => $data['title'], 'body' => $data['body'], 'url' => $data['url'], 'ready' => false, 'catalog' => true];
                }

                continue;
            }
            $order = $orders->get($data['order_id']);
            if (! $order || ! OrderAlert::isCurrent($user, $order, $data)) {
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

    public function render(): View
    {
        return view('livewire.order-alerts');
    }
}
