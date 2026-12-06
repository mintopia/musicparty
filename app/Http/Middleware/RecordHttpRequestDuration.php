<?php

namespace App\Http\Middleware;

use App\Metrics\MetricsRecorder;
use App\Metrics\RequestPhases;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Services\Spotify\SpotifyMetrics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Records app time: request wall-clock minus Spotify and AI review wait. */
final class RecordHttpRequestDuration
{
    private const string STARTED_AT = '_metrics_started_at';

    private const array BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10];

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::STARTED_AT, self::nowSeconds());

        $response = $next($request);
        app(RequestPhases::class)->handlerReturned(self::nowSeconds());

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $startedAt = $request->attributes->get(self::STARTED_AT);

        if (! is_float($startedAt) || $this->isExcluded($request)) {
            return;
        }

        $now = self::nowSeconds();
        $waited = app(SpotifyMetrics::class)->waitSeconds() + app(AiReviewWait::class)->seconds();
        $appSeconds = max(0.0, $now - $startedAt - $waited);
        $route = $request->route()?->getName() ?? 'other';
        $recorder = app(MetricsRecorder::class);

        $recorder->observe(
            'http_request_duration_seconds',
            'HTTP request duration excluding Spotify and AI review wait.',
            $appSeconds,
            [
                'route' => $route,
                'method' => $request->method(),
                'status_class' => intdiv($response->getStatusCode(), 100).'xx',
            ],
            self::BUCKETS,
        );

        if (! config('prometheus.enabled')) {
            return;
        }

        foreach (app(RequestPhases::class)->breakdown($appSeconds, $now) as $phase => $seconds) {
            $recorder->observe(
                'http_request_phase_seconds',
                'App time by phase: ranking lock wait, database, serialisation, send, other.',
                $seconds,
                ['route' => $route, 'phase' => $phase],
                self::BUCKETS,
            );
        }
    }

    /** Carbon clock, so tests drive time with travel() instead of sleeping. */
    private static function nowSeconds(): float
    {
        return now()->getPreciseTimestamp(6) / 1e6;
    }

    private function isExcluded(Request $request): bool
    {
        $metrics = trim((string) config('prometheus.urls.default', 'metrics/app'), '/');
        $horizon = trim((string) config('horizon.path', 'horizon'), '/');
        $pulse = trim((string) config('pulse.path', 'pulse'), '/');

        return $request->is($metrics, "{$horizon}", "{$horizon}/*", $pulse, "{$pulse}/*", 'webhooks/*', 'broadcasting/auth');
    }
}
