<?php

namespace App\Services;

use App\Support\PushEndpoint;
use GuzzleHttp\Client;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;
use RuntimeException;

class WebPushSender
{
    public function __construct(private ?ClientInterface $http = null) {}

    public function send(array $subscription, array $message, int $ttl): int
    {
        if (! PushEndpoint::allowed($subscription['endpoint'])) {
            throw new RuntimeException('Unsupported push service.');
        }

        $client = new WebPush(
            auth: ['VAPID' => [
                'subject' => config('webpush.subject'),
                'publicKey' => config('webpush.public_key'),
                'privateKey' => config('webpush.private_key'),
            ]],
            client: $this->http ?? new Client(['timeout' => 10, 'connect_timeout' => 4, 'allow_redirects' => false]),
            logger: new NullLogger,
        );

        $report = $client->sendOneNotification(
            Subscription::create([...$subscription, 'contentEncoding' => ContentEncoding::aes128gcm]),
            json_encode($message, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ['TTL' => $ttl, 'urgency' => 'high', 'topic' => $message['tag']],
        );

        return $report->getResponse()?->getStatusCode() ?? 0;
    }
}
