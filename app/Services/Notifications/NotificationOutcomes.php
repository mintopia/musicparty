<?php

namespace App\Services\Notifications;

use App\Enums\NotificationDestination;
use App\Models\PartyNotification;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Records what happened to a delivery on the Notification row. Auto-disable on a gone address belongs in failed().
 */
class NotificationOutcomes
{
    public const int DEFAULT_RETRY_AFTER_SECONDS = 5;

    public const string CONNECTION_ERROR = 'Could not connect to the address.';

    private const int REMOTE_MESSAGE_LIMIT = 200;

    public function sent(PartyNotification $notification): void
    {
        $notification->forceFill(['last_sent_at' => now(), 'last_error' => null, 'last_error_at' => null])->save();
    }

    public function failed(PartyNotification $notification, string $error, ?Response $response = null): void
    {
        $notification->forceFill(['last_error' => Str::limit($error, 500), 'last_error_at' => now()]);

        $reason = $response === null ? null : $this->goneReason($notification, $response);
        if ($reason !== null) {
            $notification->forceFill(['enabled' => false, 'disabled_reason' => $reason]);
        }

        $notification->save();
    }

    /**
     * Whether the failure means the address is permanently gone, so the Notification should switch itself off.
     */
    public function isGone(PartyNotification $notification, Response $response): bool
    {
        return $this->goneReason($notification, $response) !== null;
    }

    protected function goneReason(PartyNotification $notification, Response $response): ?string
    {
        $status = $response->status();
        if ($notification->destination() === NotificationDestination::Discord) {
            return match ($status) {
                404, 410 => 'Discord says this webhook was deleted',
                401 => "Discord rejected this webhook's token",
                default => null,
            };
        }

        return $status === 410 ? 'The address says it is gone (HTTP 410)' : null;
    }

    /**
     * The status, plus the remote's own `message` when it sent one, stripped of markup and truncated.
     */
    public function describe(Response $response): string
    {
        $remote = $response->json('message');
        $message = is_string($remote) ? Str::limit(Str::squish(strip_tags($remote)), self::REMOTE_MESSAGE_LIMIT) : '';

        return $message === '' ? "HTTP {$response->status()}" : "HTTP {$response->status()}: {$message}";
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
