<?php

namespace App\Services\Artwork;

use App\Enums\ArtworkCacheResult;
use App\Metrics\OperationalMetrics;
use App\Support\Outbound\EndpointGuard;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

class ArtworkFetcher
{
    public const int TIMEOUT_SECONDS = 10;

    public const int MAX_BYTES = 5 * 1024 * 1024;

    private const int BYTES_CACHE_SECONDS = 60;

    private const int LOCK_SECONDS = 15;

    private const int LOCK_WAIT_SECONDS = 10;

    /** @var array<string, string> */
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function __construct(private readonly EndpointGuard $guard) {}

    public function disk(): Filesystem
    {
        return Storage::disk('artwork');
    }

    public static function key(string $source): string
    {
        return hash('sha256', $source);
    }

    /**
     * The cached file's path on the artwork disk, fetching it from the provider first when it is missing; null when it cannot be had.
     */
    public function path(string $source): ?string
    {
        $key = self::key($source);

        $metrics = app(OperationalMetrics::class);
        $cached = $this->cachedPath($key);
        if ($cached !== null) {
            $metrics->artworkCache(ArtworkCacheResult::Hit);

            return $cached;
        }

        $path = $this->fetchOnce($source, $key);
        $metrics->artworkCache($path === null ? ArtworkCacheResult::Error : ArtworkCacheResult::Miss);

        return $path;
    }

    /**
     * Total size of the cached files, cached briefly because it walks the whole disk.
     */
    public static function cachedBytes(): int
    {
        return Cache::remember('metrics:artwork-bytes', self::BYTES_CACHE_SECONDS, function (): int {
            $disk = Storage::disk('artwork');

            return array_sum(array_map(fn (string $path): int => $disk->size($path), $disk->allFiles()));
        });
    }

    public function cachedPath(string $key): ?string
    {
        foreach (self::EXTENSIONS as $extension) {
            $path = self::pathFor($key, $extension);
            if ($this->disk()->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private static function pathFor(string $key, string $extension): string
    {
        return substr($key, 0, 2).'/'.substr($key, 2, 2)."/{$key}.{$extension}";
    }

    private function fetchOnce(string $source, string $key): ?string
    {
        try {
            return Cache::lock("artwork:{$key}", self::LOCK_SECONDS)->block(
                self::LOCK_WAIT_SECONDS,
                fn (): ?string => $this->cachedPath($key) ?? $this->download($source, $key),
            );
        } catch (LockTimeoutException) {
            return null;
        }
    }

    private function download(string $source, string $key): ?string
    {
        try {
            $addresses = $this->guard->assertSafe($source);
            $response = Http::withOptions($this->guard->pinnedOptions($source, $addresses) + [
                'on_headers' => function (ResponseInterface $response): void {
                    if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                        throw new RuntimeException('Artwork is too large');
                    }
                },
            ])->timeout(self::TIMEOUT_SECONDS)->accept('image/*')->get($source);
        } catch (Throwable) {
            return null;
        }

        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $body = $response->body();
        if (! $response->successful() || ! isset(self::EXTENSIONS[$type]) || $body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $path = self::pathFor($key, self::EXTENSIONS[$type]);
        $temporary = "{$path}.".bin2hex(random_bytes(4)).'.tmp';
        $this->disk()->put($temporary, $body);
        $this->disk()->move($temporary, $path);

        return $path;
    }
}
