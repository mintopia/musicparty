<?php

namespace App\Enums;

use App\Models\Party;
use App\Services\Notifications\Messages\FlagResolvedMessage;
use App\Services\Notifications\Messages\NotificationMessage;
use App\Services\Notifications\Messages\ProblemMessage;
use App\Services\Notifications\Messages\RequestAddedMessage;
use App\Services\Notifications\Messages\RequestFlaggedMessage;
use App\Services\Notifications\Messages\TrackPlayingMessage;

/**
 * The registry of Notification events. To add one: add a case and its definition(), and a NotificationMessage class.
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
        return $this->definition()['label'];
    }

    public function description(): string
    {
        return $this->definition()['description'];
    }

    /**
     * Seconds to wait before posting, so a burst of events collapses into the latest one.
     */
    public function debounceSeconds(): int
    {
        return $this->definition()['debounce'] ?? 0;
    }

    /**
     * Builds the message for this event; $subjectId is the id of the record that triggered it, $context any details that cannot be re-read later.
     *
     * @param  array<string, mixed>  $context
     */
    public function message(Party $party, int $subjectId, array $context = []): NotificationMessage
    {
        return new ($this->definition()['message'])($party, $subjectId, $context);
    }

    /**
     * A made-up message for Send test, in the same shape as the real one.
     */
    public function sampleMessage(Party $party): NotificationMessage
    {
        return $this->definition()['message']::sample($party);
    }

    /**
     * @return array{label: string, description: string, message: class-string<NotificationMessage>, debounce?: int}
     */
    private function definition(): array
    {
        return match ($this) {
            self::TrackPlaying => ['label' => 'Track Playing', 'description' => 'Posted when the playing track changes.', 'message' => TrackPlayingMessage::class, 'debounce' => 5],
            self::Problems => ['label' => 'Problems', 'description' => 'Posted when a Dashboard attention issue starts, and when it clears.', 'message' => ProblemMessage::class],
            self::RequestFlagged => ['label' => 'Request Flagged', 'description' => 'Posted when a Request is held back for a Moderator to review.', 'message' => RequestFlaggedMessage::class],
            self::FlagResolved => ['label' => 'Flag Resolved', 'description' => 'Posted when a Moderator approves or rejects a Flagged Request.', 'message' => FlagResolvedMessage::class],
            self::RequestAdded => ['label' => 'Request Added', 'description' => 'Posted when a Request joins the Queue.', 'message' => RequestAddedMessage::class],
        };
    }
}
