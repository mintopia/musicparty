<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\FlagResolvedMessage;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\ProblemMessage;
use App\Services\Notifications\Messages\RequestAddedMessage;
use App\Services\Notifications\Messages\RequestFlaggedMessage;
use App\Services\Notifications\Messages\SampleFlaggedMessage;
use App\Services\Notifications\Messages\SampleProblemMessage;
use App\Services\Notifications\Messages\SampleTrackMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case, then a label, description and debounce here, and a NotificationMessage in message().
 */
enum NotificationEvent: string
{
    case TrackPlaying = 'track.playing';
    case Problems = 'problems';
    case RequestFlagged = 'request.flagged';
    case FlagResolved = 'request.flag_resolved';
    case RequestAdded = 'request.added';

    public function label(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Track Playing',
            self::Problems => 'Problems',
            self::RequestFlagged => 'Request Flagged',
            self::FlagResolved => 'Flag Resolved',
            self::RequestAdded => 'Request Added',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TrackPlaying => 'Posted when the playing track changes.',
            self::Problems => 'Posted when a Dashboard attention issue starts, and when it clears.',
            self::RequestFlagged => 'Posted when a Request is held back for a Moderator to review.',
            self::FlagResolved => 'Posted when a Moderator approves or rejects a Flagged Request.',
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
            self::Problems => 0,
            self::RequestFlagged, self::FlagResolved => 0,
            self::RequestAdded => 0,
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
            self::Problems => new ProblemMessage($party, $subjectId),
            self::RequestFlagged => new RequestFlaggedMessage($party, $subjectId),
            self::FlagResolved => new FlagResolvedMessage($party, $context),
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
            self::Problems => new SampleProblemMessage($party),
            self::RequestFlagged => new SampleFlaggedMessage($party),
            self::FlagResolved => new FlagResolvedMessage($party, [
                'track' => ['id' => 'sample-track', 'name' => 'Sample Track', 'url' => null, 'artists' => ['Sample Artist']],
                'requested_by' => 'Sample Guest',
                'outcome' => FlagResolvedMessage::APPROVED,
                'resolved_by' => 'Sample Moderator',
            ]),
        };
    }
}
