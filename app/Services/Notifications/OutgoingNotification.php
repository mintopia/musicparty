<?php

namespace App\Services\Notifications;

use App\Enums\NotificationDestination;

/**
 * A fully built request, ready for the sender. Signing adds to $headers in the builder.
 */
final readonly class OutgoingNotification
{
    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $url,
        public NotificationDestination $destination,
        public array $body,
        public array $headers = [],
    ) {}

    /**
     * The exact bytes posted, so the signature and the request agree.
     */
    public function json(): string
    {
        return json_encode($this->body, JSON_THROW_ON_ERROR);
    }
}
