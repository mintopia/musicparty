<?php

namespace App\Observers;

use App\Enums\NotificationEvent;
use App\Events\UpcomingSong\RemovedEvent;
use App\Events\UpcomingSong\UpdatedEvent;
use App\Jobs\BroadcastRequestReady;
use App\Models\UpcomingSong;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Queue\QueueListing;

class UpcomingSongObserver
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function created(UpcomingSong $upcomingSong): void
    {
        QueueListing::forget($upcomingSong->party_id);
        if ($upcomingSong->flagged_at === null) {
            UpdatedEvent::dispatch($upcomingSong);
        }
        $this->scheduleReadyBroadcast($upcomingSong);
        if ($upcomingSong->flagged_at === null && $upcomingSong->user_id !== null) {
            $this->notifications->dispatch($upcomingSong->party, NotificationEvent::RequestAdded, $upcomingSong->id);
        }
    }

    public function updated(UpcomingSong $upcomingSong): void
    {
        QueueListing::forget($upcomingSong->party_id);
        if ($upcomingSong->queued_at) {
            RemovedEvent::dispatch($upcomingSong->party, $upcomingSong->id, played: true);
        } elseif ($upcomingSong->flagged_at === null) {
            UpdatedEvent::dispatch($upcomingSong);
        }
        if ($upcomingSong->wasChanged('not_before')) {
            $this->scheduleReadyBroadcast($upcomingSong);
        }
    }

    public function deleted(UpcomingSong $upcomingSong): void
    {
        QueueListing::forget($upcomingSong->party_id);
        RemovedEvent::dispatch($upcomingSong->party, $upcomingSong->id);
    }

    private function scheduleReadyBroadcast(UpcomingSong $upcomingSong): void
    {
        $notBefore = $upcomingSong->not_before;
        if ($notBefore === null || ! $notBefore->isFuture() || $upcomingSong->queued_at !== null) {
            return;
        }

        BroadcastRequestReady::dispatch($upcomingSong->id, $notBefore->getTimestamp())->delay($notBefore);
    }
}
