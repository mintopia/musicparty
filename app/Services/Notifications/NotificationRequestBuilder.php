<?php

namespace App\Services\Notifications;

use App\Enums\NotificationDestination;
use App\Models\PartyNotification;
use App\Services\Notifications\Messages\NotificationMessage;

/**
 * Turns a Notification and a message into the request for its destination: the Discord body, or the signed JSON envelope.
 */
class NotificationRequestBuilder
{
    public const int ENVELOPE_VERSION = 1;

    public function build(PartyNotification $notification, NotificationMessage $message, bool $test = false): OutgoingNotification
    {
        $url = (string) $notification->url;
        $destination = NotificationDestination::detect($url);

        return match ($destination) {
            NotificationDestination::Discord => new OutgoingNotification($url, $destination, $this->discord($message, $test)),
            NotificationDestination::Json => new OutgoingNotification($url, $destination, $this->envelope($notification, $message, $test)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(PartyNotification $notification, NotificationMessage $message, bool $test): array
    {
        $party = $notification->party;

        return [
            'event' => $notification->event->value,
            'version' => self::ENVELOPE_VERSION,
            'sent_at' => now()->toIso8601String(),
            'test' => $test,
            'party' => ['name' => $party->name, 'code' => $party->code],
            'data' => $message->data(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function discord(NotificationMessage $message, bool $test): array
    {
        $body = $message->discord();
        if ($test && isset($body['embeds'][0]['title'])) {
            $body['embeds'][0]['title'] = '[Test] '.$body['embeds'][0]['title'];
        }

        return $body;
    }
}
