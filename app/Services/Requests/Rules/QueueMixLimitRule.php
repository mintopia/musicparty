<?php

namespace App\Services\Requests\Rules;

use App\Services\Music\Data\Track;
use App\Services\Requests\RequestContext;
use App\Services\Requests\RequestDecision;
use App\Services\Requests\RequestRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class QueueMixLimitRule implements RequestRule
{
    public function decide(RequestContext $context, Track $track): RequestDecision
    {
        $party = $context->party;
        if (($party->max_artist_in_queue === null && $party->max_album_in_queue === null) || $party->isTrustedRequester($context->member)) {
            return RequestDecision::allow();
        }

        if ($party->max_artist_in_queue !== null) {
            $counts = $context->remember('queue-artist-counts', fn (): array => $this->artistCounts($context));
            foreach ($track->artists as $artist) {
                $waiting = $counts[$artist->id] ?? 0;
                if ($waiting >= $party->max_artist_in_queue) {
                    return RequestDecision::reject("There are already {$waiting} ".($waiting === 1 ? 'track' : 'tracks')." by {$artist->name} in the queue");
                }
            }
        }

        if ($party->max_album_in_queue !== null) {
            $counts = $context->remember('queue-album-counts', fn (): array => $this->albumCounts($context));
            $waiting = $counts[$track->album->id] ?? 0;
            if ($waiting >= $party->max_album_in_queue) {
                return RequestDecision::reject("There are already {$waiting} ".($waiting === 1 ? 'track' : 'tracks')." from {$track->album->name} in the queue");
            }
        }

        return RequestDecision::allow();
    }

    /**
     * @return array<string, int> Waiting human Requests keyed by provider artist id
     */
    protected function artistCounts(RequestContext $context): array
    {
        $ids = array_values(array_unique(array_merge(...array_map(fn (Track $track): array => array_map(fn ($artist): string => $artist->id, $track->artists), $context->tracks))));

        return $this->waiting($context)
            ->join('artist_song', 'artist_song.song_id', '=', 'upcoming_songs.song_id')
            ->join('artists', 'artists.id', '=', 'artist_song.artist_id')
            ->where('artists.provider_id', $context->party->provider_id)
            ->whereIn('artists.provider_artist_id', $ids)
            ->groupBy('artists.provider_artist_id')
            ->selectRaw('artists.provider_artist_id as provider_ref, count(*) as total')
            ->pluck('total', 'provider_ref')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * @return array<string, int> Waiting human Requests keyed by provider album id
     */
    protected function albumCounts(RequestContext $context): array
    {
        $ids = array_values(array_unique(array_map(fn (Track $track): string => $track->album->id, $context->tracks)));

        return $this->waiting($context)
            ->join('songs', 'songs.id', '=', 'upcoming_songs.song_id')
            ->join('albums', 'albums.id', '=', 'songs.album_id')
            ->where('albums.provider_id', $context->party->provider_id)
            ->whereIn('albums.provider_album_id', $ids)
            ->groupBy('albums.provider_album_id')
            ->selectRaw('albums.provider_album_id as provider_ref, count(*) as total')
            ->pluck('total', 'provider_ref')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    protected function waiting(RequestContext $context): Builder
    {
        return DB::table('upcoming_songs')
            ->where('upcoming_songs.party_id', $context->party->id)
            ->whereNull('upcoming_songs.queued_at')
            ->whereNotNull('upcoming_songs.user_id');
    }
}
