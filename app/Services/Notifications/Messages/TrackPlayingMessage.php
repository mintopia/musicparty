<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;
use App\Models\PlayedSong;

class TrackPlayingMessage extends NotificationMessage
{
    use DescribesTrack;

    public const string FALLBACK_LABEL = 'Fallback Playlist';

    private ?PlayedSong $played = null;

    public static function sample(Party $party): static
    {
        $upcoming = SampleRecords::request();
        $played = (new PlayedSong)->setRelation('song', $upcoming->song)->setRelation('upcoming', $upcoming);
        $message = new static($party);
        $message->played = $played;

        return $message;
    }

    public function isCurrent(): bool
    {
        $latest = PlayedSong::query()->where('party_id', $this->party->id)->orderByDesc('played_at')->orderByDesc('id')->value('id');

        return $latest === $this->subjectId;
    }

    public function data(): array
    {
        $played = $this->played();
        $requester = self::requesterName($played->upcoming?->user);

        return [
            'track' => self::albumTrackData($played->song),
            'requested_by' => $requester,
            'source' => $requester === null ? 'fallback' : 'request',
        ];
    }

    protected function embed(): array
    {
        $played = $this->played();

        return self::albumEmbed($played->song, self::requestedByLine($played->upcoming?->user) ?? self::FALLBACK_LABEL);
    }

    private function played(): PlayedSong
    {
        return $this->played ??= PlayedSong::query()->with(['song.album', 'song.artists', 'upcoming.user'])->findOrFail($this->subjectId);
    }
}
