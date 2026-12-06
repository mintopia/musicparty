<?php

namespace App\Services\Demo;

/**
 * An invented catalogue for marketing screenshots. Nothing here names a real artist, and the cover art is generated, so it is safe to publish.
 */
class DemoCatalogue
{
    public const string PROVIDER_ID = 'spotify';

    private const string ID_PREFIX = 'demo';

    /** @var list<string> */
    private const array PALETTE = ['#066fd1', '#4299e1', '#17a2b8', '#6f42c1', '#ae3ec9', '#f59f00', '#2fb344', '#d63939'];

    /**
     * @var list<array{artist: string, album: string, tracks: list<array{string, int}>}>
     */
    private const array ALBUMS = [
        ['artist' => 'Packet Loss', 'album' => 'Lag Spike', 'tracks' => [['Ping of Death', 214], ['Rubber Banding', 187], ['Host Migration', 241], ['Ready Check', 199]]],
        ['artist' => 'Packet Loss', 'album' => 'Respawn Timer', 'tracks' => [['Ten Seconds', 203], ['Spectator Mode', 226], ['Last Alive', 252]]],
        ['artist' => 'The Cable Managers', 'album' => 'Cat6 Dreams', 'tracks' => [['Patch Panel', 195], ['Crossover', 218], ['Unmanaged Switch', 233], ['Link Light', 176]]],
        ['artist' => 'The Cable Managers', 'album' => 'Gigabit Summer', 'tracks' => [['Daisy Chain', 207], ['Power Strip Blues', 221]]],
        ['artist' => 'Neon Overclock', 'album' => 'Thermal Throttle', 'tracks' => [['Stock Cooler', 189], ['Liquid Nitrogen', 245], ['Benchmark Night', 212], ['Fan Curve', 198]]],
        ['artist' => 'Neon Overclock', 'album' => 'Boost Clock', 'tracks' => [['Silicon Lottery', 231], ['Voltage Offset', 204]]],
        ['artist' => 'Dial-Up Disco', 'album' => 'Handshake', 'tracks' => [['56k Modem', 217], ['Busy Signal', 183], ['Carrier Detect', 238], ['Do Not Pick Up', 201]]],
        ['artist' => 'Dial-Up Disco', 'album' => 'Party Line', 'tracks' => [['Three-Way Call', 224], ['Hold Music', 196]]],
        ['artist' => 'Cooldown Kid', 'album' => 'Hold Position', 'tracks' => [['Final Circle', 209], ['Loot Goblin', 192], ['Supply Drop', 236]]],
        ['artist' => 'Cooldown Kid', 'album' => 'Save Scum', 'tracks' => [['Quick Load', 185], ['Checkpoint', 228]]],
        ['artist' => 'Midnight Frag', 'album' => 'Sudden Death', 'tracks' => [['Overtime', 215], ['Clutch', 194], ['Gg No Re', 247], ['Rematch', 202]]],
        ['artist' => 'Midnight Frag', 'album' => 'Warm Up Lap', 'tracks' => [['Aim Trainer', 188], ['Crosshair', 219]]],
    ];

    /**
     * @return list<DemoTrack>
     */
    public function tracks(): array
    {
        $tracks = [];
        foreach (self::ALBUMS as $albumIndex => $album) {
            foreach ($album['tracks'] as $trackIndex => [$name, $seconds]) {
                $tracks[] = new DemoTrack(
                    id: sprintf('%s-track-%02d-%02d', self::ID_PREFIX, $albumIndex + 1, $trackIndex + 1),
                    name: $name,
                    durationMs: $seconds * 1000,
                    albumId: sprintf('%s-album-%02d', self::ID_PREFIX, $albumIndex + 1),
                    albumName: $album['album'],
                    artistId: self::artistId($album['artist']),
                    artistName: $album['artist'],
                    coverUrl: self::coverUrl($albumIndex),
                );
            }
        }

        return $tracks;
    }

    public function track(string $name): DemoTrack
    {
        foreach ($this->tracks() as $track) {
            if ($track->name === $name) {
                return $track;
            }
        }

        throw new \InvalidArgumentException("No demo track named {$name}");
    }

    private static function artistId(string $artist): string
    {
        return self::ID_PREFIX.'-artist-'.substr(md5($artist), 0, 10);
    }

    /**
     * Abstract cover art as an inline SVG, derived from the album's position so it never changes between runs.
     */
    private static function coverUrl(int $albumIndex): string
    {
        $first = self::PALETTE[$albumIndex % count(self::PALETTE)];
        $second = self::PALETTE[($albumIndex * 3 + 2) % count(self::PALETTE)];
        $cx = 20 + (($albumIndex * 37) % 60);
        $cy = 25 + (($albumIndex * 53) % 50);
        $radius = 18 + (($albumIndex * 11) % 22);
        $angle = ($albumIndex * 47) % 180;

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><linearGradient id="g" gradientTransform="rotate({$angle} .5 .5)"><stop offset="0" stop-color="{$first}"/><stop offset="1" stop-color="{$second}"/></linearGradient></defs><rect width="100" height="100" fill="url(#g)"/><circle cx="{$cx}" cy="{$cy}" r="{$radius}" fill="#fff" fill-opacity=".22"/><circle cx="{$cy}" cy="{$cx}" r="{$radius}" fill="none" stroke="#fff" stroke-opacity=".4" stroke-width="3"/><path d="M0 82 Q{$cx} 62 55 80 T100 70 V100 H0Z" fill="#000" fill-opacity=".25"/></svg>
SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
