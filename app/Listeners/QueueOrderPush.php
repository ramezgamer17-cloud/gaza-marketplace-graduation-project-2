<?php

namespace App\Listeners;

use App\Jobs\SendWebPush;
use App\Models\PushSubscription;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;
use Throwable;

class QueueOrderPush
{
    public function handle(NotificationSent $event): void
    {
        $notification = $event->response;
        if ($event->channel !== 'database' || ! $notification instanceof DatabaseNotification
            || (! isset($notification->data['catalog_id']) && (! in_array($notification->data['panel'] ?? null, ['vendor', 'company', 'delivery'], true)
            || ! isset($notification->data['order_id'], $notification->data['stage'])))
            || ! PushSubscription::configured()) {
            return;
        }

        // Optional push delivery must never interrupt checkout or a delivery transition.
        try {
            $devices = PushSubscription::where('user_id', $notification->notifiable_id)->pluck('id');
            foreach ($devices as $id) {
                SendWebPush::dispatch($id, $notification->id)->afterCommit();
            }
        } catch (Throwable $exception) {
            Log::warning('Could not queue order push', ['error' => $exception::class]);
        }
    }
}
