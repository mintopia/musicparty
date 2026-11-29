<?php

namespace App\Services\Notifications\Messages;

/**
 * One event's content in each destination format. Implementations hold their own subject.
 */
interface NotificationMessage
{
    /**
     * False when the subject was superseded or removed while the delivery waited, so nothing should be posted.
     */
    public function isCurrent(): bool;

    /**
     * The Discord webhook body, including empty allowed_mentions.
     *
     * @return array<string, mixed>
     */
    public function discord(): array;

    /**
     * The `data` member of the JSON envelope.
     *
     * @return array<string, mixed>
     */
    public function data(): array;
}
