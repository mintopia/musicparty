<?php

namespace Tests\Support;

use SpotifyWebAPI\SpotifyWebAPI;
use SpotifyWebAPI\SpotifyWebAPIException;

class FakeSpotify extends SpotifyWebAPI
{
    /** @var array<int, array{method: string, args: array<int, mixed>}> */
    public array $calls = [];

    /** @var array<string, mixed> */
    protected array $responses = [];

    /** @var array<string, list<mixed>> */
    protected array $sequences = [];

    public static function install(): self
    {
        $fake = new self;
        app()->bind(SpotifyWebAPI::class, fn () => $fake);

        return $fake;
    }

    public static function installUnlessBound(): void
    {
        if (! app()->bound(SpotifyWebAPI::class)) {
            self::install();
        }
    }

    public function respond(string $method, mixed $response): self
    {
        $this->responses[$method] = $response;

        return $this;
    }

    /**
     * Each call to the method takes the next outcome (a Throwable is thrown); the last one then repeats.
     *
     * @param  list<mixed>  $outcomes
     */
    public function respondInSequence(string $method, array $outcomes): self
    {
        $this->sequences[$method] = $outcomes;

        return $this;
    }

    /**
     * @param  array<int, string>  $spotifyIds
     */
    public function withBackupPlaylist(array $spotifyIds): self
    {
        $items = array_map(fn (string $id) => (object) [
            'added_at' => '2024-01-01T00:00:00Z',
            'is_local' => false,
            'track' => self::track($id),
        ], $spotifyIds);

        return $this->respond('getPlaylistTracks', (object) [
            'href' => 'https://api.spotify.com/v1/playlists/backup/tracks',
            'items' => $items,
            'limit' => 50,
            'next' => null,
            'offset' => 0,
            'previous' => null,
            'total' => count($items),
        ]);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function callsTo(string $method): array
    {
        return array_values(array_map(
            fn (array $call) => $call['args'],
            array_filter($this->calls, fn (array $call) => $call['method'] === $method)
        ));
    }

    public static function track(string $id = 'track1XXXXXXXXXXXXXXXX', string $name = 'Test Track'): object
    {
        return (object) [
            'id' => $id,
            'type' => 'track',
            'uri' => "spotify:track:{$id}",
            'name' => $name,
            'duration_ms' => 200000,
            'explicit' => false,
            'is_local' => false,
            'is_playable' => true,
            'popularity' => 50,
            'album' => (object) [
                'id' => "album-{$id}",
                'name' => 'Test Album',
                'type' => 'album',
                'images' => [
                    (object) ['url' => "https://i.scdn.co/image/{$id}", 'height' => 640, 'width' => 640],
                ],
                'artists' => [self::artist()],
            ],
            'artists' => [self::artist()],
        ];
    }

    public static function artist(string $id = 'artist1XXXXXXXXXXXXXXX', string $name = 'Test Artist'): object
    {
        return (object) ['id' => $id, 'type' => 'artist', 'name' => $name, 'uri' => "spotify:artist:{$id}"];
    }

    public static function album(string $id = 'album1XXXXXXXXXXXXXXXX', string $name = 'Test Album', string $type = 'album', string $releaseDate = '1998-03-24'): object
    {
        return (object) [
            'id' => $id,
            'type' => 'album',
            'album_type' => $type,
            'name' => $name,
            'release_date' => $releaseDate,
            'images' => [(object) ['url' => "https://i.scdn.co/image/{$id}", 'height' => 640, 'width' => 640]],
            'artists' => [self::artist()],
        ];
    }

    public static function artistWithImage(string $id = 'artist1XXXXXXXXXXXXXXX', string $name = 'Test Artist'): object
    {
        return (object) [...(array) self::artist($id, $name), 'images' => [(object) ['url' => "https://i.scdn.co/image/{$id}"]]];
    }

    /**
     * @param  array<int, object>  $tracks
     * @param  array<int, object>  $albums
     * @param  array<int, object>  $artists
     */
    public static function searchResponse(array $tracks = [], array $albums = [], array $artists = [], ?int $trackTotal = null, ?int $albumTotal = null, ?int $artistTotal = null): object
    {
        $paging = fn (array $items, ?int $total): object => (object) ['items' => $items, 'total' => $total ?? count($items), 'limit' => 10, 'offset' => 0];

        return (object) [
            'tracks' => $paging($tracks, $trackTotal),
            'albums' => $paging($albums, $albumTotal),
            'artists' => $paging($artists, $artistTotal),
        ];
    }

    public static function device(string $id = 'device1'): object
    {
        return (object) [
            'id' => $id,
            'is_active' => true,
            'is_private_session' => false,
            'is_restricted' => false,
            'name' => 'Test Speaker',
            'type' => 'Speaker',
            'volume_percent' => 50,
        ];
    }

    public static function playback(?object $track = null, bool $playing = true, int $progressMs = 1000): object
    {
        return (object) [
            'device' => self::device(),
            'is_playing' => $playing,
            'progress_ms' => $progressMs,
            'item' => $track,
            'currently_playing_type' => 'track',
            'repeat_state' => 'off',
            'shuffle_state' => false,
        ];
    }

    public function createPlaylist(string|array|object $userId, array|object $options = []): array|object
    {
        if (! isset(((array) $options)['name'])) {
            throw new SpotifyWebAPIException('Missing required field: name', 400);
        }

        return $this->record(__FUNCTION__, func_get_args());
    }

    public function replacePlaylistTracks(string $playlistId, string|array $tracks): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function me(): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getMyCurrentPlaybackInfo(array|object $options = []): array|object|null
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function addPlaylistTracks(string $playlistId, string|array $tracks, array|object $options = []): string|bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getMyQueue()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getMyDevices(): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getMyPlaylists(array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getMyRecentTracks(array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getPlaylist(string $playlistId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getPlaylistTracks(string $playlistId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getAlbum(string $albumId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getArtist(string $artistId): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getArtistTopTracks(string $artistId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getArtistAlbums(string $artistId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function getTrack(string $trackId, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function search(string $query, string|array $type, array|object $options = []): array|object
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function changeMyDevice(array|object $options): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function next(string $deviceId = ''): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function pause(string $deviceId = ''): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function play(string $deviceId = '', array|object $options = []): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function previous(string $deviceId = ''): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function queue(string $trackUri, string $deviceId = ''): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function seek(array|object $options): bool
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    protected function record(string $method, array $args): mixed
    {
        $this->calls[] = ['method' => $method, 'args' => $args];

        if (isset($this->sequences[$method])) {
            $response = count($this->sequences[$method]) > 1 ? array_shift($this->sequences[$method]) : $this->sequences[$method][0];
        } else {
            $response = $this->responses[$method] ?? $this->defaultResponse($method);
        }
        if ($response instanceof \Throwable) {
            throw $response;
        }

        return $response;
    }

    protected function defaultResponse(string $method): mixed
    {
        return match ($method) {
            'getMyCurrentPlaybackInfo' => null,
            'me' => (object) ['id' => 'me1'],
            'createPlaylist' => (object) ['id' => 'newpl', 'name' => 'Music Party Context', 'owner' => (object) ['id' => 'me1', 'display_name' => 'Me'], 'tracks' => (object) ['total' => 0]],
            'getMyQueue' => (object) ['currently_playing' => null, 'queue' => []],
            'getMyDevices' => (object) ['devices' => [self::device()]],
            'getMyPlaylists', 'getMyRecentTracks' => (object) ['items' => [], 'total' => 0, 'limit' => 50, 'offset' => 0, 'next' => null],
            'getPlaylistTracks' => (object) ['items' => [], 'total' => 0, 'limit' => 50, 'offset' => 0, 'next' => null],
            'search' => self::searchResponse(),
            'getTrack' => self::track(),
            default => true,
        };
    }
}
