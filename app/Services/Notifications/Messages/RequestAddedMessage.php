<?php

namespace App\Services\Notifications\Messages;

use App\Models\Artist;
use App\Models\Party;
use App\Models\Theme;
use App\Models\UpcomingSong;
use App\Services\ActiveTheme;

class RequestAddedMessage implements NotificationMessage
{
    private ?UpcomingSong $request = null;

    public function __construct(private readonly Party $party, private readonly int $upcomingSongId) {}

    public function isCurrent(): bool
    {
        return UpcomingSong::query()->whereKey($this->upcomingSongId)->whereNull('flagged_at')->exists();
    }

    public function discord(): array
    {
        $song = $this->request()->song;
        $artists = implode(', ', $this->artistNames());

        return [
            'embeds' => [array_filter([
                'title' => $song->name,
                'url' => $this->trackUrl(),
                'description' => "{$artists} · {$song->album->name}\nRequested by {$this->requesterName()}",
                'color' => $this->accentColour(),
                'thumbnail' => $song->album->image_url !== '' ? ['url' => $song->album->image_url] : null,
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ], fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        $song = $this->request()->song;

        return [
            'track' => [
                'id' => $song->provider_track_id,
                'name' => $song->name,
                'url' => $this->trackUrl(),
                'artists' => $this->artistNames(),
                'album' => ['name' => $song->album->name, 'image_url' => $song->album->image_url],
                'length_ms' => (int) $song->length,
            ],
            'requested_by' => $this->requesterName(),
        ];
    }

    private function request(): UpcomingSong
    {
        return $this->request ??= UpcomingSong::query()->with(['song.album', 'song.artists', 'user'])->findOrFail($this->upcomingSongId);
    }

    /**
     * @return list<string>
     */
    private function artistNames(): array
    {
        return array_values($this->request()->song->artists->map(fn (Artist $artist): string => $artist->name)->all());
    }

    private function requesterName(): ?string
    {
        return $this->request()->user?->nickname;
    }

    private function trackUrl(): ?string
    {
        $song = $this->request()->song;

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
