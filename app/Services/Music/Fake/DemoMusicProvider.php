<?php

namespace App\Services\Music\Fake;

use App\Services\Demo\DemoCatalogue;
use App\Services\Demo\DemoTrack;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\Artist;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use Carbon\CarbonImmutable;

/**
 * Serves the real-music DemoCatalogue offline as the 'spotify' provider, for marketing screenshots.
 */
class DemoMusicProvider extends FakeMusicProvider
{
    public function __construct(private readonly DemoCatalogue $catalogue = new DemoCatalogue)
    {
        parent::__construct();

        $this->tracks = [];
        foreach ($this->catalogue->tracks() as $demo) {
            $this->tracks[$demo->id] = self::toTrack($demo);
        }
    }

    public function id(): string
    {
        return DemoCatalogue::PROVIDER_ID;
    }

    public function displayName(): string
    {
        return 'Spotify';
    }

    public static function artworkHosts(): array
    {
        return SpotifyMusicProvider::artworkHosts();
    }

    /**
     * Always the same track at the same position, re-sampled on every poll, so a poller finding nothing never clears the demo Party's now playing track.
     */
    public function currentPlayback(): ?PlaybackState
    {
        $this->record(__FUNCTION__, func_get_args());
        $track = $this->catalogue->track(DemoCatalogue::NOW_PLAYING);

        return new PlaybackState(
            isPlaying: true,
            trackId: $track->id,
            linkedFromId: null,
            durationMs: $track->durationMs,
            progressMs: DemoCatalogue::NOW_PLAYING_PROGRESS_MS,
            sampledAt: CarbonImmutable::now(),
            shuffle: false,
            repeat: 'off',
            deviceId: 'demo-speakers',
            deviceName: 'Party Speakers',
            source: PlaybackSource::Polling,
        );
    }

    public function resolveTrackReference(string $reference): ?string
    {
        $prefix = preg_quote(DemoCatalogue::PROVIDER_ID.':track:', '/');

        return preg_match("/^{$prefix}([A-Za-z0-9-]+)$/D", $reference, $matches) === 1 ? $matches[1] : null;
    }

    public function getArtist(string $id): ?Artist
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->artistFor($id);
    }

    protected function matchingArtists(string $query): array
    {
        $needle = mb_strtolower($query);
        $artists = [];
        foreach ($this->tracks as $track) {
            $ref = $track->artists[0];
            if (isset($artists[$ref->id]) || ($needle !== '' && ! str_contains(mb_strtolower($ref->name), $needle))) {
                continue;
            }
            $artists[$ref->id] = new Artist($ref, $track->album->imageUrl);
        }

        return array_values($artists);
    }

    private function artistFor(string $id): ?Artist
    {
        $tracks = $this->tracksByArtist($id);

        return $tracks === [] ? null : new Artist($tracks[0]->artists[0], $tracks[0]->album->imageUrl);
    }

    private static function toTrack(DemoTrack $demo): Track
    {
        return new Track(
            DemoCatalogue::PROVIDER_ID,
            $demo->id,
            $demo->name,
            $demo->durationMs,
            false,
            true,
            new AlbumRef($demo->albumId, $demo->albumName, $demo->coverUrl),
            [new ArtistRef($demo->artistId, $demo->artistName)],
        );
    }
}
