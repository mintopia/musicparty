<?php

namespace App\Services\Notifications;

use App\Enums\NotificationDestination;
use App\Models\PartyNotification;
use App\Services\Notifications\Messages\NamesItsEvent;
use App\Services\Notifications\Messages\NotificationMessage;

/**
 * Turns a Notification and a message into the request for its destination: the Discord body, or the signed JSON envelope.
 */
class NotificationRequestBuilder
{
    public const int ENVELOPE_VERSION = 1;

    public function __construct(private readonly NotificationSigner $signer) {}

    public function build(PartyNotification $notification, NotificationMessage $message, bool $test = false): OutgoingNotification
    {
        $url = (string) $notification->url;
        $destination = NotificationDestination::detect($url);

        return match ($destination) {
            NotificationDestination::Discord => new OutgoingNotification($url, $destination, $this->discord($message, $test)),
            NotificationDestination::Json => $this->signed($notification, $url, $destination, $this->envelope($notification, $message, $test)),
        };
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function signed(PartyNotification $notification, string $url, NotificationDestination $destination, array $body): OutgoingNotification
    {
        $unsigned = new OutgoingNotification($url, $destination, $body);
        $signature = $this->signer->sign($notification->party, $unsigned->json());

        return new OutgoingNotification($url, $destination, $body, [NotificationSigner::HEADER => $signature]);
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(PartyNotification $notification, NotificationMessage $message, bool $test): array
    {
        $party = $notification->party;

        return [
            'event' => $message instanceof NamesItsEvent ? $message->eventName() : $notification->event->value,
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
