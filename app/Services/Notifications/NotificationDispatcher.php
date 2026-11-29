<?php

namespace App\Services\Notifications;

use App\Enums\NotificationEvent;
use App\Jobs\DeliverNotification;
use App\Models\Party;
use App\Models\PartyNotification;

/**
 * The single entry point for producing a Notification: call dispatch() from wherever an event happens.
 */
class NotificationDispatcher
{
    /**
     * @param  array<string, mixed>  $context  Details the message needs that cannot be re-read at send time, such as a deleted record.
     */
    public function dispatch(Party $party, NotificationEvent $event, int $subjectId, array $context = []): void
    {
        $notification = PartyNotification::query()
            ->where('party_id', $party->id)
            ->where('event', $event)
            ->where('enabled', true)
            ->first();

        if ($notification === null || ! $notification->isDeliverable()) {
            return;
        }

        DeliverNotification::dispatch($notification, $subjectId, $context)->delay($event->debounceSeconds());
    }
}
