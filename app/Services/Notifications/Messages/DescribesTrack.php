<?php

namespace App\Services\Notifications\Messages;

use App\Models\Artist;
use App\Models\Song;

/**
 * Track fields shared by the Flagged Request messages.
 */
trait DescribesTrack
{
    /**
     * @return list<string>
     */
    private function artistNames(Song $song): array
    {
        return array_values($song->artists->map(fn (Artist $artist): string => $artist->name)->all());
    }

    private function trackUrl(Song $song): ?string
    {
        return $song->provider_id === 'spotify' ? "https://open.spotify.com/track/{$song->provider_track_id}" : null;
    }
}
