<?php

namespace App\Services\Notifications\Messages;

use App\Enums\NotificationColour;
use App\Models\Party;
use App\Models\UpcomingSong;

class RequestFlaggedMessage extends NotificationMessage
{
    use DescribesTrack;

    private ?UpcomingSong $upcoming = null;

    public static function sample(Party $party): static
    {
        $message = new static($party);
        $message->upcoming = SampleRecords::request();

        return $message;
    }

    public function isCurrent(): bool
    {
        $request = UpcomingSong::query()->find($this->subjectId);

        return $request !== null && $request->flagged_at !== null && $request->queued_at === null;
    }

    public function data(): array
    {
        $upcoming = $this->upcoming();

        return [
            'track' => self::trackData($upcoming->song),
            'requested_by' => self::requesterName($upcoming->user),
            'reason' => $upcoming->flag_reason,
            'moderation_url' => $this->moderationUrl(),
        ];
    }

    protected function embed(): array
    {
        $upcoming = $this->upcoming();

        return [
            'title' => $upcoming->song->name,
            'url' => self::trackUrl($upcoming->song),
            'description' => implode("\n", array_filter([
                implode(', ', self::artistNames($upcoming->song)),
                self::requestedByLine($upcoming->user),
                "Flagged: {$upcoming->flag_reason}",
                "Review it in [Moderation]({$this->moderationUrl()})",
            ])),
            'color' => NotificationColour::Warning->value,
            'author' => ['name' => 'Request Flagged'],
        ];
    }

    private function upcoming(): UpcomingSong
    {
        return $this->upcoming ??= UpcomingSong::query()->with(['song.artists', 'user'])->findOrFail($this->subjectId);
    }

    private function moderationUrl(): string
    {
        return route('parties.flagged.index', $this->party->code);
    }
}
