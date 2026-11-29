<?php

namespace App\Services\Notifications\Messages;

use App\Enums\FlagOutcome;
use App\Enums\NotificationColour;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;

/**
 * Built from a snapshot taken at resolution, because a rejected Request is deleted before the message is sent.
 */
class FlagResolvedMessage extends NotificationMessage
{
    use DescribesTrack;

    /**
     * @return array{track: array{id: string, name: string, url: string|null, artists: list<string>}, requested_by: string|null, outcome: string, resolved_by: string|null}
     */
    public static function snapshot(UpcomingSong $request, FlagOutcome $outcome, ?User $moderator): array
    {
        $request->loadMissing(['song.artists', 'user']);

        return [
            'track' => self::trackData($request->song),
            'requested_by' => self::requesterName($request->user),
            'outcome' => $outcome->value,
            'resolved_by' => self::requesterName($moderator),
        ];
    }

    public static function sample(Party $party): static
    {
        return new static($party, context: self::snapshot(SampleRecords::request(), FlagOutcome::Approved, SampleRecords::user('Sample Moderator')));
    }

    public function isCurrent(): bool
    {
        return true;
    }

    public function data(): array
    {
        return $this->context;
    }

    protected function embed(): array
    {
        $outcome = FlagOutcome::from($this->context['outcome']);
        $resolvedBy = $this->context['resolved_by'];

        return [
            'title' => $this->context['track']['name'],
            'url' => $this->context['track']['url'],
            'description' => implode("\n", array_filter([
                implode(', ', $this->context['track']['artists']),
                $this->context['requested_by'] === null ? null : "Requested by {$this->context['requested_by']}",
                $resolvedBy === null ? $outcome->label() : "{$outcome->label()} by {$resolvedBy}",
            ])),
            'color' => ($outcome === FlagOutcome::Approved ? NotificationColour::Approved : NotificationColour::Rejected)->value,
            'author' => ['name' => "Flag Resolved: {$outcome->label()}"],
        ];
    }
}
