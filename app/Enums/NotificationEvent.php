<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\FlagResolvedMessage;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\RequestFlaggedMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case, then a label, description and debounce here, and a NotificationMessage in message().
 */
enum NotificationEvent: string
{
    case TrackPlaying = 'track.playing';
    case RequestFlagged = 'request.flagged';
    case FlagResolved = 'request.flag_resolved';

    public function label(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Track Playing',
            self::RequestFlagged => 'Request Flagged',
            self::FlagResolved => 'Flag Resolved',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Posted when the playing track changes.',
            self::RequestFlagged => 'Posted when a Request is held back for a Moderator to review.',
            self::FlagResolved => 'Posted when a Moderator approves or rejects a Flagged Request.',
        };
    }

    /**
     * Seconds to wait before posting, so a burst of events collapses into the latest one.
     */
    public function debounceSeconds(): int
    {
        return match ($this) {
            self::TrackPlaying => 5,
            self::RequestFlagged, self::FlagResolved => 0,
        };
    }

    /**
     * Builds the message for this event; $subjectId is the id of the record that triggered it, $context any details that cannot be re-read later.
     *
     * @param  array<string, mixed>  $context
     */
    public function message(Party $party, int $subjectId, array $context = []): NotificationMessage
    {
        return match ($this) {
            self::TrackPlaying => new TrackPlayingMessage($party, $subjectId),
            self::RequestFlagged => new RequestFlaggedMessage($party, $subjectId),
            self::FlagResolved => new FlagResolvedMessage($party, $context),
        };
    }
}
