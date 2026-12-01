<?php

namespace App\Services\Notifications\Messages;

use App\Models\Artist;
use App\Models\Song;
use App\Models\User;
use App\Services\ActiveTheme;

/**
 * Track and requester fields shared by the messages that describe a Request.
 */
trait DescribesTrack
{
    /**
     * @return list<string>
     */
    protected static function artistNames(Song $song): array
    {
        return array_values($song->artists->map(fn (Artist $artist): string => $artist->name)->all());
    }

    protected static function trackUrl(Song $song): ?string
    {
        return $song->provider_id === 'spotify' ? "https://open.spotify.com/track/{$song->provider_track_id}" : null;
    }

    protected static function requesterName(?User $user): ?string
    {
        return $user?->nickname;
    }

    /**
     * @return array{id: string, name: string, url: string|null, artists: list<string>}
     */
    protected static function trackData(Song $song): array
    {
        return [
            'id' => $song->provider_track_id,
            'name' => $song->name,
            'url' => self::trackUrl($song),
            'artists' => self::artistNames($song),
        ];
    }

    /**
     * @return array{id: string, name: string, url: string|null, artists: list<string>, album: array{name: string, image_url: string}, length_ms: int}
     */
    protected static function albumTrackData(Song $song): array
    {
        return self::trackData($song) + [
            'album' => ['name' => $song->album->name, 'image_url' => $song->album->image_url],
            'length_ms' => (int) $song->length,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function albumEmbed(Song $song, ?string $requestLine): array
    {
        return [
            'title' => $song->name,
            'url' => self::trackUrl($song),
            'description' => implode("\n", array_filter([implode(', ', self::artistNames($song))." · {$song->album->name}", $requestLine])),
            'color' => app(ActiveTheme::class)->primaryAsInt(),
            'thumbnail' => $song->album->image_url !== '' ? ['url' => $song->album->image_url] : null,
        ];
    }

    protected static function requestedByLine(?User $user): ?string
    {
        $name = self::requesterName($user);

        return $name === null ? null : "Requested by {$name}";
    }
}
