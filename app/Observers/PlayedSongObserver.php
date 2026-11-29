<?php

namespace App\Observers;

use App\Enums\NotificationEvent;
use App\Jobs\RefreshPartyVibeSummary;
use App\Models\PlayedSong;
use App\Services\Notifications\NotificationDispatcher;

class PlayedSongObserver
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function created(PlayedSong $played): void
    {
        $this->notifications->dispatch($played->party, NotificationEvent::TrackPlaying, $played->id);
    }

    public function saved(PlayedSong $played): void
    {
        RefreshPartyVibeSummary::debounced($played->party);
    }
}
