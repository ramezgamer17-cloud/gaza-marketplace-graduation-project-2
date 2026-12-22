<?php

namespace App\Support;

class PushEndpoint
{
    // Subscriptions are client input. Only send to known browser push services.
    public static function allowed(string $endpoint): bool
    {
        return filter_var($endpoint, FILTER_VALIDATE_URL)
            && preg_match('~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)/[^\s#\\\\]+\z~D', $endpoint) === 1;
    }
}
