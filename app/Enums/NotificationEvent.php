<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\ProblemMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case, then a label, description and debounce here, and a NotificationMessage in message().
 */
enum NotificationEvent: string
{
    case TrackPlaying = 'track.playing';
    case Problems = 'problems';

    public function label(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Track Playing',
            self::Problems => 'Problems',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Posted when the playing track changes.',
            self::Problems => 'Posted when a Dashboard attention issue starts, and when it clears.',
        };
    }

    /**
     * Seconds to wait before posting, so a burst of events collapses into the latest one.
     */
    public function debounceSeconds(): int
    {
        return match ($this) {
            self::TrackPlaying => 5,
            self::Problems => 0,
        };
    }

    /**
     * Builds the message for this event; $subjectId is the id of the record that triggered it.
     */
    public function message(Party $party, int $subjectId): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new TrackPlayingMessage($party, $subjectId),
            self::Problems => new ProblemMessage($party, $subjectId),
        };
    }
}
