<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;
use App\Models\UpcomingSong;

class RequestAddedMessage extends NotificationMessage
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
        return UpcomingSong::query()->whereKey($this->subjectId)->whereNull('flagged_at')->exists();
    }

    public function data(): array
    {
        $upcoming = $this->upcoming();

        return [
            'track' => self::albumTrackData($upcoming->song),
            'requested_by' => self::requesterName($upcoming->user),
        ];
    }

    protected function embed(): array
    {
        $upcoming = $this->upcoming();

        return self::albumEmbed($upcoming->song, self::requestedByLine($upcoming->user));
    }

    private function upcoming(): UpcomingSong
    {
        return $this->upcoming ??= UpcomingSong::query()->with(['song.album', 'song.artists', 'user'])->findOrFail($this->subjectId);
    }
}
