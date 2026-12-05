<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Metrics\NullMetricsRecorder;
use App\Metrics\RedisMetricsRecorder;
use App\Metrics\RedisRegistry;
use App\Providers\PrometheusServiceProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Route;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\InMemory;
use Prometheus\Storage\Redis as RedisStorage;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

/** A bare client: Laravel's connection would add its own key prefix and never see the metrics keys. */
function metricsKeys(): array
{
    $redis = new Redis;
    $redis->connect((string) config('database.redis.default.host'), (int) config('database.redis.default.port'));
    $redis->select((int) config('database.redis.default.database'));

    return $redis->keys(PrometheusServiceProvider::redisPrefix().'*');
}

/** Plain Redis-backed registry, independent of how the app binds its own. */
function redisRegistry(): CollectorRegistry
{
    RedisStorage::setPrefix(PrometheusServiceProvider::redisPrefix());

    return new CollectorRegistry(new RedisStorage([
        'host' => (string) config('database.redis.default.host'),
        'port' => (int) config('database.redis.default.port'),
        'database' => (int) config('database.redis.default.database'),
    ]), false);
}

function enableMetricsWithRoute(): void
{
    config(['prometheus.enabled' => true, 'app.version' => '9.9.9']);
    app()->forgetInstance(CollectorRegistry::class);
    app()->forgetInstance(RedisRegistry::class);
    app()->forgetInstance(MetricsRecorder::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
}

afterEach(function () {
    app()->forgetInstance(RedisRegistry::class);
    app(RedisRegistry::class)->wipeStorage();
});

it('does not serve the app metrics endpoint under default config', function () {
    expect(config('prometheus.enabled'))->toBeFalse();

    $this->get('/metrics/app')->assertNotFound();
});

it('writes nothing to Redis when metrics are off', function () {
    $recorder = app(MetricsRecorder::class);
    $recorder->increment('jobs_total', 'Jobs', ['queue' => 'default']);
    $recorder->observe('job_seconds', 'Job time', 0.3, ['queue' => 'default']);

    expect($recorder)->toBeInstanceOf(NullMetricsRecorder::class)
        ->and(metricsKeys())->toBe([]);
});

it('uses the Redis recorder when metrics are on', function () {
    config(['prometheus.enabled' => true]);

    expect(app(MetricsRecorder::class))->toBeInstanceOf(RedisMetricsRecorder::class);
});

it('exposes counters and histograms in the shared registry', function () {
    $registry = new CollectorRegistry(new InMemory, false);
    $recorder = new RedisMetricsRecorder($registry, 'musicparty');

    $recorder->increment('jobs_total', 'Jobs', ['queue' => 'default'], 2);
    $recorder->observe('job_seconds', 'Job time', 0.3, ['queue' => 'default'], [0.1, 1.0]);

    $names = array_map(fn ($f) => $f->getName(), $registry->getMetricFamilySamples());

    expect($names)->toContain('musicparty_jobs_total', 'musicparty_job_seconds');
});

it('serves build info in Prometheus text format when enabled', function () {
    enableMetricsWithRoute();

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('musicparty_build_info{version="9.9.9"} 1', false);
});

it('shows a counter incremented in a queued job on the web endpoint', function () {
    enableMetricsWithRoute();

    $job = new class implements ShouldQueue
    {
        use Dispatchable;

        public function handle(MetricsRecorder $metrics): void
        {
            $metrics->increment('horizon_jobs_total', 'Jobs run', ['queue' => 'default']);
        }
    };
    $job::dispatchSync();

    app()->forgetInstance(RedisRegistry::class);
    app()->forgetInstance(MetricsRecorder::class);

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('musicparty_horizon_jobs_total{queue="default"} 1', false);
});

it('exports only current gauge series while keeping Redis counters', function () {
    $stale = redisRegistry();
    $stale->getOrRegisterGauge('musicparty', 'build_info', 'Music Party version', ['version'])->set(1, ['2.0.0']);
    $stale->getOrRegisterCounter('musicparty', 'horizon_jobs_total', 'Jobs run', ['queue'])->inc(['default']);

    enableMetricsWithRoute();

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('musicparty_build_info{version="9.9.9"} 1', false)
        ->assertDontSee('version="2.0.0"', false)
        ->assertSee('musicparty_horizon_jobs_total{queue="default"} 1', false);
});

it('provides a fake recorder for feature tests', function () {
    $fake = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $fake);

    app(MetricsRecorder::class)->increment('spotify_calls_total', 'Calls', ['outcome' => 'ok']);

    $fake->assertIncremented('spotify_calls_total', ['outcome' => 'ok'], 1);
});
