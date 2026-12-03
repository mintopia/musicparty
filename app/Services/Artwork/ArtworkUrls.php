<?php

namespace App\Services\Artwork;

use App\Models\Setting;
use App\Services\Music\MusicProviderFactory;

class ArtworkUrls
{
    public const string SETTING = 'artwork-cache-enabled';

    private const int SIGNATURE_LENGTH = 16;

    public function __construct(private readonly MusicProviderFactory $providers) {}

    public function enabled(): bool
    {
        return (bool) Setting::fetch(self::SETTING, false);
    }

    /**
     * The same-origin proxy URL for provider artwork when caching is on and the host is allow-listed; anything else is returned unchanged.
     *
     * @return ($url is null ? null : string)
     */
    public function url(?string $url): ?string
    {
        if ($url === null || $url === '' || ! $this->enabled() || ! $this->isAllowed($url)) {
            return $url;
        }

        return route('artwork.show', ['signature' => $this->sign($url), 'encoded' => $this->encode($url)], absolute: false);
    }

    public function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        if ($host === '') {
            return false;
        }
        foreach ($this->providers->artworkHosts() as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The source URL a proxy request refers to, or null when the signature does not match.
     */
    public function resolve(string $signature, string $encoded): ?string
    {
        $source = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($source === false || $source === '' || ! hash_equals($this->sign($source), $signature)) {
            return null;
        }

        return $source;
    }

    private function encode(string $url): string
    {
        return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    private function sign(string $url): string
    {
        return substr(hash_hmac('sha256', $url, (string) config('app.key')), 0, self::SIGNATURE_LENGTH);
    }
}
