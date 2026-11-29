<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\SampleTrackPlayingMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case, then a label, description and debounce here, and a NotificationMessage in message().
 */
enum NotificationEvent: string
{
    case TrackPlaying = 'track.playing';

    public function label(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Track Playing',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Posted when the playing track changes.',
        };
    }

    /**
     * Seconds to wait before posting, so a burst of events collapses into the latest one.
     */
    public function debounceSeconds(): int
    {
        return match ($this) {
            self::TrackPlaying => 5,
        };
    }

    /**
     * Builds the message for this event; $subjectId is the id of the record that triggered it.
     */
    public function message(Party $party, int $subjectId): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new TrackPlayingMessage($party, $subjectId),
        };
    }

    /**
     * A made-up message for Send test, in the same shape as the real one.
     */
    public function sampleMessage(Party $party): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new SampleTrackPlayingMessage($party),
        };
    }
}
