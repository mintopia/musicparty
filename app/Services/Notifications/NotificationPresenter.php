<?php

namespace App\Services\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Party;
use App\Models\PartyNotification;

/**
 * The Integrations tab's data: one entry per event, whether or not an Owner has saved it yet. Add per-row fields here.
 */
class NotificationPresenter
{
    /**
     * @return list<array{event: string, label: string, description: string, url: string|null, enabled: bool, disabled_reason: string|null, destination: string|null, last_sent_at: string|null, last_error: string|null, last_error_at: string|null}>
     */
    public function for(Party $party): array
    {
        $saved = PartyNotification::query()
            ->where('party_id', $party->id)
            ->where('integration', PartyNotification::INTEGRATION_WEBHOOK)
            ->get()
            ->keyBy(fn (PartyNotification $notification): string => $notification->event->value);

        return array_map(function (NotificationEvent $event) use ($saved): array {
            $notification = $saved->get($event->value);

            return [
                'event' => $event->value,
                'label' => $event->label(),
                'description' => $event->description(),
                'url' => $notification?->url,
                'enabled' => (bool) $notification?->enabled,
                'disabled_reason' => $notification?->disabled_reason,
                'destination' => $notification?->destination()?->value,
                'last_sent_at' => $notification?->last_sent_at?->toIso8601String(),
                'last_error' => $notification?->last_error,
                'last_error_at' => $notification?->last_error_at?->toIso8601String(),
            ];
        }, NotificationEvent::cases());
    }
}
