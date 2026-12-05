<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Services\Spotify\BackoffRequest;
use App\Services\Spotify\SpotifyBackoffException;
use App\Services\Spotify\SpotifyMetrics;
use Illuminate\Support\Facades\Cache;
use SpotifyWebAPI\SpotifyWebAPIException;

function metricsRequest(string $application, array $script): BackoffRequest
{
    return new class($application, $script) extends BackoffRequest
    {
        public function __construct(string $application, protected array $script)
        {
            parent::__construct($application);
        }

        protected function transport(string $method, string $url, string|array|object $parameters, array $headers): array
        {
            $outcome = array_shift($this->script);
            if ($outcome instanceof Throwable) {
                throw $outcome;
            }

            return ['body' => $outcome, 'headers' => [], 'status' => 200, 'url' => $url];
        }

        protected function pauseBeforeRetry(): void {}

        public function getLastResponse(): array
        {
            return ['headers' => []];
        }
    };
}

beforeEach(function () {
    Cache::flush();
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
    app()->forgetInstance(SpotifyMetrics::class);
});

it('maps each outcome to a result', function (Throwable|string $outcome, string $result) {
    $request = metricsRequest('spotify', [$outcome, $outcome]);

    try {
        $request->send('GET', 'https://api.spotify.com/v1/me');
    } catch (SpotifyWebAPIException) {
    }

    $this->metrics->assertIncremented('spotify_requests_total', ['application' => 'spotify', 'endpoint' => 'me', 'method' => 'GET', 'result' => $result], 1);
})->with([
    'ok' => ['fine', 'ok'],
    '4xx' => [new SpotifyWebAPIException('nope', 404), 'client_error'],
    '5xx' => [new SpotifyWebAPIException('boom', 500), 'server_error'],
    '504' => [new SpotifyWebAPIException('slow', 504), 'server_error'],
    'timeout' => [new SpotifyWebAPIException('cURL transport error: 28 timed out'), 'timeout'],
    'transport' => [new SpotifyWebAPIException('cURL transport error: 7 refused'), 'transport_error'],
    '429' => [new SpotifyWebAPIException('limited', 429), 'rate_limited'],
    '3xx is a non-transport HTTP failure, so client_error' => [new SpotifyWebAPIException('moved', 302), 'client_error'],
    'no status and not a cURL failure is client_error, not transport_error' => [new SpotifyWebAPIException('Unexpected body'), 'client_error'],
]);

it('counts a 429 as rate limited and skips calls while backing off', function () {
    $request = metricsRequest('spotifysearch', [new SpotifyWebAPIException('limited', 429)]);

    expect(fn () => $request->send('GET', 'https://api.spotify.com/v1/search?q=x'))->toThrow(SpotifyWebAPIException::class);
    expect(fn () => $request->send('GET', 'https://api.spotify.com/v1/search?q=x'))->toThrow(SpotifyBackoffException::class);

    $this->metrics->assertIncremented('spotify_rate_limited_total', ['application' => 'spotifysearch'], 1);
    $this->metrics->assertIncremented('spotify_requests_total', ['application' => 'spotifysearch', 'endpoint' => 'search', 'method' => 'GET', 'result' => 'backoff_skipped'], 1);
    $this->metrics->assertObserved('spotify_request_duration_seconds', ['application' => 'spotifysearch', 'endpoint' => 'search']);
});

it('counts a retried call as one request, one retry and one duration', function () {
    $request = metricsRequest('spotify', [new SpotifyWebAPIException('boom', 503), 'fine']);

    $request->send('GET', 'https://api.spotify.com/v1/tracks/abc123');

    $this->metrics->assertIncremented('spotify_requests_total', ['application' => 'spotify', 'endpoint' => 'tracks', 'method' => 'GET', 'result' => 'ok'], 1);
    $this->metrics->assertIncremented('spotify_retries_total', ['application' => 'spotify', 'endpoint' => 'tracks'], 1);
    expect($this->metrics->observationCount('spotify_request_duration_seconds'))->toBe(1);
});

it('collapses URLs to fixed endpoint groups without ids', function (string $url, string $group) {
    expect(app(SpotifyMetrics::class)->endpointGroup($url))->toBe($group);
})->with([
    ['https://api.spotify.com/v1/search?q=secret', 'search'],
    ['https://api.spotify.com/v1/me/player/queue?uri=spotify:track:abc', 'queue'],
    ['https://api.spotify.com/v1/me/player/play', 'player'],
    ['https://api.spotify.com/v1/playlists/37i9dQ/tracks', 'playlists'],
    ['https://api.spotify.com/v1/users/someone/playlists', 'playlists'],
    ['https://api.spotify.com/v1/tracks/abc', 'tracks'],
    ['https://api.spotify.com/v1/me', 'me'],
    ['https://accounts.spotify.com/api/token', 'token'],
    ['https://api.spotify.com/v1/albums/abc', 'other'],
]);

it('accumulates wait per request scope', function () {
    metricsRequest('spotify', ['fine'])->send('GET', 'https://api.spotify.com/v1/me');
    $metrics = app(SpotifyMetrics::class);

    expect($metrics->waitSeconds())->toBeGreaterThan(0.0);

    app()->forgetScopedInstances();

    expect(app(SpotifyMetrics::class))->not->toBe($metrics)
        ->and(app(SpotifyMetrics::class)->waitSeconds())->toBe(0.0);
});

it('reports the backoff gauge as 1 per application while backing off and 0 after', function () {
    expect(SpotifyMetrics::backoffSamples())->toBe([[0, ['spotify']], [0, ['spotifysearch']]]);

    $request = metricsRequest('spotify', [new SpotifyWebAPIException('limited', 429)]);
    try {
        $request->send('GET', 'https://api.spotify.com/v1/me');
    } catch (SpotifyWebAPIException) {
    }

    expect(SpotifyMetrics::backoffSamples())->toBe([[1, ['spotify']], [0, ['spotifysearch']]]);

    Cache::flush();

    expect(SpotifyMetrics::backoffSamples())->toBe([[0, ['spotify']], [0, ['spotifysearch']]]);
});
