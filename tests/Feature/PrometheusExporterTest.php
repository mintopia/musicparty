<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Metrics\NullMetricsRecorder;
use App\Metrics\RedisMetricsRecorder;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\InMemory;

it('does not serve the app metrics endpoint under default config', function () {
    expect(config('prometheus.enabled'))->toBeFalse();

    $this->get('/metrics/app')->assertNotFound();
});

it('records nothing when metrics are off', function () {
    expect(app(MetricsRecorder::class))->toBeInstanceOf(NullMetricsRecorder::class);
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
    config(['prometheus.enabled' => true, 'app.version' => '9.9.9']);
    app()->forgetInstance(CollectorRegistry::class);
    app()->scoped(CollectorRegistry::class, fn () => new CollectorRegistry(new InMemory, false));
    app()->make(App\Providers\PrometheusServiceProvider::class, ['app' => app()])->boot();
    Illuminate\Support\Facades\Route::get('/metrics/app', Spatie\Prometheus\Http\Controllers\PrometheusMetricsController::class)
        ->name('prometheus.default');

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('musicparty_build_info{version="9.9.9"} 1', false);
});

it('provides a fake recorder for feature tests', function () {
    $fake = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $fake);

    app(MetricsRecorder::class)->increment('spotify_calls_total', 'Calls', ['outcome' => 'ok']);

    $fake->assertIncremented('spotify_calls_total', ['outcome' => 'ok'], 1);
});
