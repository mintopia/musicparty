<?php

namespace App\Services\Spotify;

use App\Metrics\MetricsRecorder;
use SpotifyWebAPI\SpotifyWebAPIException;

/** Spotify call metrics; scoped so the accumulated wait resets per Octane request. */
final class SpotifyMetrics
{
    public const array APPLICATIONS = ['spotify', 'spotifysearch'];

    private const array BUCKETS = [0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10, 30];

    private float $waitSeconds = 0.0;

    public function __construct(private readonly MetricsRecorder $metrics) {}

    /**
     * @return list<array{int, list<string>}>
     */
    public static function backoffSamples(): array
    {
        return array_map(
            fn (string $application): array => [BackoffRequest::backoffRemaining($application) > 0 ? 1 : 0, [$application]],
            self::APPLICATIONS,
        );
    }

    public function waitSeconds(): float
    {
        return $this->waitSeconds;
    }

    public function endpointGroup(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return match (true) {
            str_starts_with($path, '/api/token') => 'token',
            str_starts_with($path, '/v1/search') => 'search',
            str_starts_with($path, '/v1/me/player/queue') => 'queue',
            str_starts_with($path, '/v1/me/player') => 'player',
            str_starts_with($path, '/v1/playlists'), (bool) preg_match('#^/v1/users/[^/]+/playlists#', $path), str_starts_with($path, '/v1/me/playlists') => 'playlists',
            str_starts_with($path, '/v1/tracks') => 'tracks',
            $path === '/v1/me' => 'me',
            default => 'other',
        };
    }

    public function resultFor(?SpotifyWebAPIException $e): string
    {
        if ($e === null) {
            return 'ok';
        }

        return match (true) {
            $e->isRateLimited() => 'rate_limited',
            BackoffRequest::isTimeout($e) => 'timeout',
            BackoffRequest::transportErrno($e) !== null => 'transport_error',
            $e->getCode() >= 500 => 'server_error',
            $e->getCode() >= 400 => 'client_error',
            default => 'transport_error',
        };
    }

    public function recordCall(string $application, string $method, string $url, string $result, float $seconds, bool $retried): void
    {
        $endpoint = $this->endpointGroup($url);

        $this->metrics->increment('spotify_requests_total', 'Spotify API calls by application, endpoint group, method and result', [
            'application' => $application,
            'endpoint' => $endpoint,
            'method' => strtoupper($method),
            'result' => $result,
        ]);
        $this->metrics->observe('spotify_request_duration_seconds', 'Spotify API call duration, including any retry', $seconds, [
            'application' => $application,
            'endpoint' => $endpoint,
        ], self::BUCKETS);

        if ($retried) {
            $this->metrics->increment('spotify_retries_total', 'Spotify API calls retried after a transient failure', [
                'application' => $application,
                'endpoint' => $endpoint,
            ]);
        }

        if ($result === 'rate_limited') {
            $this->metrics->increment('spotify_rate_limited_total', 'Spotify API calls answered with 429', ['application' => $application]);
        }

        $this->waitSeconds += $seconds;
    }

    public function recordBackoffSkipped(string $application, string $method, string $url): void
    {
        $this->metrics->increment('spotify_requests_total', 'Spotify API calls by application, endpoint group, method and result', [
            'application' => $application,
            'endpoint' => $this->endpointGroup($url),
            'method' => strtoupper($method),
            'result' => 'backoff_skipped',
        ]);
    }

    public function recordTokenRefresh(string $result): void
    {
        $this->metrics->increment('spotify_token_refreshes_total', 'Spotify access token refreshes by result', ['result' => $result]);
    }
}
