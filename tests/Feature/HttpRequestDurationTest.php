<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Services\Spotify\SpotifyMetrics;
use Illuminate\Support\Facades\Route;

const DURATION = 'http_request_duration_seconds';

beforeEach(function () {
    $this->freezeTime();
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
    app()->forgetInstance(SpotifyMetrics::class);
    app()->forgetInstance(AiReviewWait::class);

    Route::get('/_t/named', fn () => 'ok')->name('t.named');
    Route::get('/_t/unnamed', fn () => 'ok');
    Route::get('/_t/slow', function () {
        $this->travel(400)->milliseconds();
        app(AiReviewWait::class)->add(0.2);

        return 'ok';
    })->name('t.slow');
    Route::get('/_t/boom', fn () => abort(503))->name('t.boom');
    Route::get('/_t/fast-sleep', function () {
        $this->travel(150)->milliseconds();

        return 'ok';
    })->name('t.fast');
    Route::get('/webhooks/_t', fn () => 'ok')->name('t.webhook');
});

it('labels named routes with route, method and status class', function () {
    $this->get('/_t/named')->assertOk();
    $this->get('/_t/boom')->assertStatus(503);

    $this->metrics->assertObserved(DURATION, ['route' => 't.named', 'method' => 'GET', 'status_class' => '2xx']);
    $this->metrics->assertObserved(DURATION, ['route' => 't.boom', 'method' => 'GET', 'status_class' => '5xx']);
});

it('labels unnamed routes and 404s as other', function () {
    $this->get('/_t/unnamed')->assertOk();
    $this->get('/_t/missing')->assertNotFound();

    $this->metrics->assertObserved(DURATION, ['route' => 'other', 'method' => 'GET', 'status_class' => '2xx']);
    $this->metrics->assertObserved(DURATION, ['route' => 'other', 'method' => 'GET', 'status_class' => '4xx']);
});

it('excludes metrics, horizon, pulse, webhooks and broadcasting auth', function (string $path) {
    $this->get($path);

    expect($this->metrics->observationCount(DURATION))->toBe(0);
})->with(['/metrics/app', '/horizon', '/horizon/api/stats', '/pulse', '/webhooks/_t', '/broadcasting/auth']);

it('subtracts Spotify and AI review wait from app time', function () {
    app(SpotifyMetrics::class)->recordCall('spotify', 'GET', 'https://api.spotify.com/v1/me', 'ok', 0.2, false);
    $this->get('/_t/slow')->assertOk();

    [$value] = $this->metrics->observedValues(DURATION, ['route' => 't.slow', 'method' => 'GET', 'status_class' => '2xx']);
    expect($value)->toEqualWithDelta(0.0, 1e-6);
});

it('resets per-request accumulators between Octane requests', function () {
    app(SpotifyMetrics::class)->recordCall('spotify', 'GET', 'https://api.spotify.com/v1/me', 'ok', 5.0, false);
    app(AiReviewWait::class)->add(5.0);

    app()->forgetScopedInstances();
    app()->instance(MetricsRecorder::class, $this->metrics);

    expect(app(SpotifyMetrics::class)->waitSeconds())->toBe(0.0)
        ->and(app(AiReviewWait::class)->seconds())->toBe(0.0);

    $this->get('/_t/fast-sleep')->assertOk();

    [$value] = $this->metrics->observedValues(DURATION, ['route' => 't.fast', 'method' => 'GET', 'status_class' => '2xx']);
    expect($value)->toEqualWithDelta(0.15, 1e-6);
});
