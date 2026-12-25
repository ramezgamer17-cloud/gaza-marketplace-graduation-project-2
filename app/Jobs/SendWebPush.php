<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Services\WebPushSender;
use App\Support\OrderAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendWebPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30];

    public int $expiresAt;

    public function __construct(public string $deviceId, public ?string $notificationId = null)
    {
        $this->expiresAt = now()->addMinutes(5)->timestamp;
        $this->onQueue(config('webpush.queue'));
    }

    public function handle(WebPushSender $sender): void
    {
        $ttl = $this->expiresAt - now()->timestamp;
        if ($ttl <= 0 || ! PushSubscription::configured()) {
            return;
        }

        $device = PushSubscription::with('user')->find($this->deviceId);
        if (! $device?->user || ! PushSubscription::eligible($device->user)) {
            return;
        }

        $message = $this->message($device);
        if (! $message) {
            return;
        }

        try {
            $status = $sender->send($device->subscription, $message, $ttl);
        } catch (Throwable $exception) {
            // Provider errors can include endpoint tokens. Never put those in failed_jobs or logs.
            throw new RuntimeException('Web Push transport error ('.$exception::class.').');
        }

        if (in_array($status, [404, 410], true)) {
            $device->delete();
        } elseif ($status === 0 || $status >= 500 || in_array($status, [408, 429], true)) {
            throw new RuntimeException("Temporary Web Push error ($status).");
        } elseif ($status < 200 || $status >= 300) {
            Log::warning('Web Push request rejected', ['status' => $status]);
        }
    }

    private function message(PushSubscription $device): ?array
    {
        if ($this->notificationId === null) {
            return [
                'title' => 'سوق غزة',
                'body' => 'وصل إشعار التجربة. ستصلك تنبيهات الطلبات على هذا الجهاز.',
                'tag' => 'souq-test',
                'url' => '/account#order-push',
            ];
        }

        $user = $device->user;
        $notification = $user->unreadNotifications()->find($this->notificationId);
        $data = $notification?->data;
        if (isset($data['catalog_id'])) {
            return ['title' => 'سوق غزة · '.$data['title'], 'body' => $data['body'],
                'tag' => 'catalog-'.$notification->id, 'url' => '/favorites'];
        }
        if (! isset($data['order_id']) || ! ($order = Order::find($data['order_id']))
            || ! OrderAlert::isCurrent($user, $order, $data)) {
            return null;
        }

        // Keep personal details, addresses and amounts off the lock screen.
        $ready = $data['stage'] === 'ready';

        return [
            'title' => 'سوق غزة · '.$data['title'],
            'body' => match ($data['panel']) {
                'vendor' => 'وصلك طلب جديد. افتح الطلب لمراجعته وبدء التحضير.',
                'company' => $ready ? 'الطلب جاهز للاستلام. تابع إسناده وتوصيله.' : 'وصلك طلب توصيل جديد. افتح الطلب لمتابعة المندوب.',
                'delivery' => $ready ? 'توجّه إلى المتجر لاستلام الطلب وابدأ التوصيل بعد الاستلام.' : 'انتظر حتى يجهّز المتجر الطلب. سنُشعرك عند الجاهزية.',
            },
            'tag' => 'order-'.$order->id,
            'url' => '/'.$data['panel'].'/orders/'.$order->id.'/edit',
        ];
    }
}
