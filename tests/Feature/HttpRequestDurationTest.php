<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Metrics\RequestPhases;
use App\Models\Party;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Mods\ModExtensions;
use App\Services\Queue\QueueListing;
use App\Services\QueueSelector;
use App\Services\Spotify\SpotifyMetrics;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;

const DURATION = 'http_request_duration_seconds';

beforeEach(function () {
    $this->freezeTime();
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
    app()->forgetInstance(SpotifyMetrics::class);
    app()->forgetInstance(AiReviewWait::class);
    app()->forgetInstance(RequestPhases::class);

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

const PHASE = 'http_request_phase_seconds';

function phaseValue(string $route, string $phase): float
{
    return test()->metrics->observedValues(PHASE, ['route' => $route, 'phase' => $phase])[0];
}

final class TravelsOnTerminate
{
    public function handle($request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(): void
    {
        test()->travel(30)->milliseconds();
    }
}

final class SlowToSerialise implements JsonSerializable
{
    public function jsonSerialize(): array
    {
        test()->travel(80)->milliseconds();

        return ['ok' => true];
    }
}

it('records each phase with its own duration under the route label', function () {
    config(['prometheus.enabled' => true]);
    Route::get('/_t/phased', function () {
        $this->travel(100)->milliseconds();
        app(RequestPhases::class)->addDb(0.04);
        app(RequestPhases::class)->addLockWait(0.02);

        return new SlowToSerialise;
    })->name('t.phased')->middleware(TravelsOnTerminate::class);

    $this->get('/_t/phased')->assertOk();

    expect(phaseValue('t.phased', 'db'))->toEqualWithDelta(0.04, 1e-6)
        ->and(phaseValue('t.phased', 'lock_wait'))->toEqualWithDelta(0.02, 1e-6)
        ->and(phaseValue('t.phased', 'serialisation'))->toEqualWithDelta(0.08, 1e-6)
        ->and(phaseValue('t.phased', 'send'))->toEqualWithDelta(0.03, 1e-6)
        ->and(phaseValue('t.phased', 'other'))->toEqualWithDelta(0.04, 1e-6);
});

it('adds the phases up to app time', function () {
    config(['prometheus.enabled' => true]);
    Route::get('/_t/sum', function () {
        $this->travel(250)->milliseconds();
        app(RequestPhases::class)->addLockWait(0.1);
        app(RequestPhases::class)->addDb(0.05);

        return 'ok';
    })->name('t.sum');

    $this->get('/_t/sum')->assertOk();

    [$app] = $this->metrics->observedValues(DURATION, ['route' => 't.sum', 'method' => 'GET', 'status_class' => '2xx']);
    $sum = array_sum(array_map(fn (string $p): float => phaseValue('t.sum', $p), ['lock_wait', 'db', 'serialisation', 'send', 'other']));
    expect($sum)->toEqualWithDelta($app, 1e-6);
});

it('times database queries into the db phase', function () {
    config(['prometheus.enabled' => true]);
    Route::get('/_t/query', function () {
        DB::select('select 1');

        return 'ok';
    })->name('t.query');

    $this->get('/_t/query')->assertOk();

    expect(phaseValue('t.query', 'db'))->toBeGreaterThan(0.0);
});

it('records no phases when metrics are disabled', function () {
    config(['prometheus.enabled' => false]);

    $this->get('/_t/named')->assertOk();

    expect($this->metrics->observationCount(PHASE))->toBe(0);
});

it('records ranking lock wait under the route label when the lock is won after waiting', function () {
    config(['prometheus.enabled' => true]);
    Sleep::fake();
    Sleep::syncWithCarbon();
    $party = Party::factory()->create();
    $held = Cache::lock(QueueListing::lockName($party->id), 10);
    $held->get();
    Sleep::whenFakingSleep(fn () => $held->release());
    $listing = new QueueListing(app(QueueSelector::class), app(ModExtensions::class));
    Route::get('/_t/rank', fn () => response()->json($listing->placement($party, 1)))->name('t.rank');

    $this->get('/_t/rank')->assertOk();

    expect(phaseValue('t.rank', 'lock_wait'))->toEqualWithDelta(0.025, 1e-6);
});

it('records ranking lock wait under the route label when the wait times out', function () {
    config(['prometheus.enabled' => true]);
    Sleep::fake();
    Sleep::syncWithCarbon();
    $party = Party::factory()->create();
    Cache::lock(QueueListing::lockName($party->id), 10)->get();
    $listing = new QueueListing(app(QueueSelector::class), app(ModExtensions::class), lockWaitSeconds: 1);
    Route::get('/_t/rank-timeout', fn () => response()->json($listing->placement($party, 1)))->name('t.rank_timeout');

    $this->get('/_t/rank-timeout')->assertOk();

    expect(phaseValue('t.rank_timeout', 'lock_wait'))->toBeGreaterThan(0.9);
});
