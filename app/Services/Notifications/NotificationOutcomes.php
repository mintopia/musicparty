<?php

namespace App\Services\Notifications;

use App\Models\PartyNotification;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Records what happened to a delivery on the Notification row. Auto-disable on a gone address belongs in failed().
 */
class NotificationOutcomes
{
    public const int DEFAULT_RETRY_AFTER_SECONDS = 5;

    public function sent(PartyNotification $notification): void
    {
        $notification->forceFill(['last_sent_at' => now(), 'last_error' => null, 'last_error_at' => null])->save();
    }

    public function failed(PartyNotification $notification, string $error, ?Response $response = null): void
    {
        $notification->forceFill(['last_error' => Str::limit($error, 500), 'last_error_at' => now()])->save();
    }

    public function describe(Response $response): string
    {
        return "HTTP {$response->status()}";
    }

    /**
     * Seconds to wait before retrying a 429, from Discord's `retry_after` body or the Retry-After header.
     */
    public function retryAfter(Response $response): int
    {
        $seconds = $response->json('retry_after') ?? $response->header('Retry-After');

        return is_numeric($seconds) ? max(1, (int) ceil((float) $seconds)) : self::DEFAULT_RETRY_AFTER_SECONDS;
    }
}
