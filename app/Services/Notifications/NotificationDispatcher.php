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
    public function dispatch(Party $party, NotificationEvent $event, int $subjectId): void
    {
        $notification = PartyNotification::query()
            ->where('party_id', $party->id)
            ->where('event', $event)
            ->where('enabled', true)
            ->first();

        if ($notification === null || ! $notification->isDeliverable()) {
            return;
        }

        DeliverNotification::dispatch($notification, $subjectId)->delay($event->debounceSeconds());
    }
}
