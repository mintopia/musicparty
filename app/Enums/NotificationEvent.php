<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\RequestAddedMessage;
use App\Services\Notifications\Messages\SampleTrackMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case, then a label, description and debounce here, and a NotificationMessage in message().
 */
enum NotificationEvent: string
{
    case TrackPlaying = 'track.playing';
    case RequestAdded = 'request.added';

    public function label(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Track Playing',
            self::RequestAdded => 'Request Added',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Posted when the playing track changes.',
            self::RequestAdded => 'Posted when a Request joins the Queue.',
        };
    }

    /**
     * Seconds to wait before posting, so a burst of events collapses into the latest one.
     */
    public function debounceSeconds(): int
    {
        return match ($this) {
            self::TrackPlaying => 5,
            self::RequestAdded => 0,
        };
    }

    /**
     * Builds the message for this event; $subjectId is the id of the record that triggered it.
     */
    public function message(Party $party, int $subjectId): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new TrackPlayingMessage($party, $subjectId),
            self::RequestAdded => new RequestAddedMessage($party, $subjectId),
        };
    }

    /**
     * A made-up message for Send test, in the same shape as the real one.
     */
    public function sampleMessage(Party $party): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new SampleTrackMessage($party, includeSource: true),
            self::RequestAdded => new SampleTrackMessage($party),
        };
    }
}
