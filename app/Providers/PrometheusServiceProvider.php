<?php

namespace App\Providers;

use App\Metrics\MetricsRecorder;
use App\Metrics\NullMetricsRecorder;
use App\Metrics\RedisMetricsRecorder;
use App\Metrics\UserGauges;
use App\Mods\AiRequestReview\AiReviewBreaker;
use App\Mods\AiRequestReview\AiReviewMetrics;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Services\Spotify\BackoffRequest;
use App\Services\Spotify\SpotifyMetrics;
use Illuminate\Support\ServiceProvider;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\Redis;
use Spatie\Prometheus\Facades\Prometheus;

class PrometheusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AiReviewWait::class);
        $this->app->scoped(SpotifyMetrics::class);

        $this->app->scoped(CollectorRegistry::class, fn (): CollectorRegistry => new CollectorRegistry($this->redisStorage(), false));

        $this->app->scoped(MetricsRecorder::class, fn ($app): MetricsRecorder => $app['config']->get('prometheus.enabled')
            ? new RedisMetricsRecorder($app->make(CollectorRegistry::class), (string) $app['config']->get('prometheus.default_namespace'))
            : new NullMetricsRecorder);
    }

    public function boot(): void
    {
        if (! config('prometheus.enabled')) {
            return;
        }

        Prometheus::addGauge('Build info')
            ->name('build_info')
            ->helpText('Music Party version')
            ->labels(['version'])
            ->value(1, [(string) config('app.version')]);

        Prometheus::addGauge('Users by state')
            ->name('users')
            ->helpText('Users by state: total, signed in within 24 hours, suspended')
            ->labels(['state'])
            ->value(fn (): array => UserGauges::samples());

        Prometheus::addGauge('AI review circuit breakers open')
            ->name('ai_review_breaker_open')
            ->helpText('Parties whose AI review circuit breaker is currently open')
            ->value(fn (): int => AiReviewMetrics::openBreakers($this->app->make(AiReviewBreaker::class)));

        Prometheus::addGauge('Spotify backoff active')
            ->name('spotify_backoff_active')
            ->helpText('1 while the shared Spotify 429 backoff is on, per application')
            ->labels(['application'])
            ->value(fn (): array => array_map(
                fn (string $application): array => [BackoffRequest::backoffRemaining($application) > 0 ? 1 : 0, [$application]],
                SpotifyMetrics::APPLICATIONS,
            ));
    }

    private function redisStorage(): Redis
    {
        /** @var array<string, mixed> $redis */
        $redis = config('database.redis.default');

        Redis::setPrefix('musicparty_metrics');

        return new Redis([
            'host' => $redis['host'],
            'port' => (int) $redis['port'],
            'password' => $redis['password'] === 'null' ? null : $redis['password'],
            'database' => (int) $redis['database'],
        ]);
    }
}
