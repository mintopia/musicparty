<?php

namespace App\Services\Notifications\Messages;

use App\Models\Artist;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Theme;
use App\Models\User;
use App\Services\ActiveTheme;

class TrackPlayingMessage implements NotificationMessage
{
    public const string FALLBACK_LABEL = 'Fallback Playlist';

    private ?PlayedSong $played = null;

    public function __construct(private readonly Party $party, private readonly int $playedSongId) {}

    public function isCurrent(): bool
    {
        $latest = PlayedSong::query()->where('party_id', $this->party->id)->orderByDesc('played_at')->orderByDesc('id')->value('id');

        return $latest === $this->playedSongId;
    }

    public function discord(): array
    {
        $song = $this->played()->song;
        $artists = implode(', ', $this->artistNames());
        $requester = $this->requesterName();

        return [
            'embeds' => [array_filter([
                'title' => $song->name,
                'url' => $this->trackUrl(),
                'description' => "{$artists} · {$song->album->name}\n".($requester === null ? self::FALLBACK_LABEL : "Requested by {$requester}"),
                'color' => $this->accentColour(),
                'thumbnail' => $song->album->image_url !== '' ? ['url' => $song->album->image_url] : null,
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ], fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        $song = $this->played()->song;
        $requester = $this->requesterName();

        return [
            'track' => [
                'id' => $song->provider_track_id,
                'name' => $song->name,
                'url' => $this->trackUrl(),
                'artists' => $this->artistNames(),
                'album' => ['name' => $song->album->name, 'image_url' => $song->album->image_url],
                'length_ms' => (int) $song->length,
            ],
            'requested_by' => $requester,
            'source' => $requester === null ? 'fallback' : 'request',
        ];
    }

    private function played(): PlayedSong
    {
        return $this->played ??= PlayedSong::query()->with(['song.album', 'song.artists', 'upcoming.user'])->findOrFail($this->playedSongId);
    }

    /**
     * @return list<string>
     */
    private function artistNames(): array
    {
        return array_values($this->played()->song->artists->map(fn (Artist $artist): string => $artist->name)->all());
    }

    private function requesterName(): ?string
    {
        $user = $this->played()->upcoming?->user;

        return $user instanceof User ? $user->nickname : null;
    }

    private function trackUrl(): ?string
    {
        $song = $this->played()->song;

        return $song->provider_id === 'spotify' ? "https://open.spotify.com/track/{$song->provider_track_id}" : null;
    }

    private function accentColour(): int
    {
        $hex = ltrim(app(ActiveTheme::class)->current()?->validTokens()['primary'] ?? Theme::COLOUR_DEFAULTS['primary'], '#');
        if (strlen($hex) <= 4) {
            $hex = implode('', array_map(fn (string $c): string => $c.$c, str_split(substr($hex, 0, 3))));
        }

        return (int) hexdec(substr($hex, 0, 6));
    }
}
