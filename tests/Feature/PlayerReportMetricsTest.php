<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Metrics\PlayerGauges;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Providers\PrometheusServiceProvider;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Prometheus\CollectorRegistry;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;
use Tests\Support\FakeSpotify;

function reportMetricsParty(): Party
{
    FakeSpotify::install();
    Cache::flush();
    app(FakeMusicProvider::class)->withTrack(new Track('fake', 'A', 'Name A', 200000, false, true, new AlbumRef('album-A', 'Album', null), [new ArtistRef('artist1XXXXXXXXXXXXXXX', 'Artist')]));

    return Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'poll' => true]);
}

function reportMetricsState(PlaybackSource $source, int $progressMs = 1000, int $afterSeconds = 0): PlaybackState
{
    return new PlaybackState(true, 'A', null, 200000, $progressMs, CarbonImmutable::now()->addSeconds($afterSeconds), false, 'off', 'dev-1', 'Device', $source);
}

beforeEach(function () {
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
});

it('counts an applied report and observes its apply duration per source', function (PlaybackSource $source, string $label) {
    $party = reportMetricsParty();

    app(PlaybackSync::class)->apply($party, reportMetricsState($source));

    $this->metrics->assertIncremented('player_reports_total', ['source' => $label, 'outcome' => 'applied'], 1);
    $this->metrics->assertObserved('player_report_apply_seconds', ['source' => $label]);
})->with([
    'web player' => [PlaybackSource::WebPlayer, 'web_player'],
    'encore' => [PlaybackSource::Encore, 'encore'],
    'polling' => [PlaybackSource::Polling, 'polling'],
    'webhook' => [PlaybackSource::Webhook, 'playback_webhook'],
]);

it('counts a progress-only report as a heartbeat', function () {
    $party = reportMetricsParty();
    $sync = app(PlaybackSync::class);
    $sync->apply($party, reportMetricsState(PlaybackSource::WebPlayer));

    $sync->apply($party->fresh(), reportMetricsState(PlaybackSource::WebPlayer, 2000, 1));

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'web_player', 'outcome' => 'heartbeat'], 1);
});

it('counts a frame received before the last applied one as stale', function () {
    $party = reportMetricsParty();
    $sync = app(PlaybackSync::class);
    $sync->apply($party, reportMetricsState(PlaybackSource::WebPlayer), 2000);

    $sync->apply($party->fresh(), reportMetricsState(PlaybackSource::WebPlayer, 5000, 2), 1000);

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'web_player', 'outcome' => 'stale'], 1);
});

it('counts a polling sync skipped because a pushed player is fresh as stale', function () {
    $party = reportMetricsParty();
    app(PlaybackSync::class)->apply($party, reportMetricsState(PlaybackSource::WebPlayer));

    app(PlaybackSync::class)->sync($party->fresh());

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'polling', 'outcome' => 'stale'], 1);
});

it('counts a debounced polling sync as throttled', function () {
    $party = reportMetricsParty();
    Cache::put($party->debounceKey(), true, 60);
    $party->forceFill(['last_updated_at' => now()])->save();

    app(PlaybackSync::class)->sync($party->fresh());

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'polling', 'outcome' => 'throttled'], 1);
});

it('counts a sync that cannot take the party lock as lock_lost', function () {
    $party = reportMetricsParty();
    $lock = Cache::lock("party-sync:{$party->id}", 30);
    $lock->get();

    expect(app(PlaybackSync::class)->sync($party, PlaybackSource::Webhook))->toBeFalse();
    $lock->release();

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'playback_webhook', 'outcome' => 'lock_lost'], 1);
});

it('counts a frame that maps to no state and a thrown error as failed', function () {
    $party = reportMetricsParty();
    $sync = app(PlaybackSync::class);

    $sync->apply($party, fn (): ?PlaybackState => null, null, PlaybackSource::Encore);
    expect(fn () => $sync->apply($party, fn (): PlaybackState => throw new RuntimeException('boom'), null, PlaybackSource::Encore))->toThrow(RuntimeException::class);

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'encore', 'outcome' => 'failed'], 2);
});

it('counts webhook requests rejected by the per-party throttle', function () {
    tuning(['webhook-burst' => 1, 'webhook-leak-per-second' => 0.01]);
    $party = Party::factory()->create();
    $url = route('webhooks.parties.soloist', $party);

    $this->postJson($url)->assertNoContent();
    $this->postJson($url)->assertStatus(429);

    $this->metrics->assertIncremented('player_reports_total', ['source' => 'playback_webhook', 'outcome' => 'throttled'], 1);
});

function reportGaugeEndpoint(): void
{
    config(['prometheus.enabled' => true]);
    app()->forgetInstance(CollectorRegistry::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
}

it('exports last report time and player source only for recently active parties', function () {
    reportGaugeEndpoint();
    $active = Party::factory()->create(['code' => 'ACTIVE', 'playback_source' => PlaybackSource::Encore, 'playback_received_at' => '2026-12-05 12:00:00']);
    UpcomingSong::factory()->for($active)->create();
    Party::factory()->create(['code' => 'QUIET', 'playback_source' => PlaybackSource::Polling, 'playback_received_at' => '2026-12-05 12:00:00']);
    Cache::forget('metrics:player-gauges');

    $body = $this->get('/metrics/app')->assertOk()->getContent();

    expect($body)
        ->toContain('musicparty_party_player_last_report_timestamp{party="ACTIVE"} '.strtotime('2026-12-05 12:00:00 UTC'))
        ->not->toContain('party="QUIET"')
        ->toContain('musicparty_parties_by_player{source="encore"} 1')
        ->toContain('musicparty_parties_by_player{source="polling"} 0')
        ->toContain('musicparty_parties_by_player{source="none"} 0');
    app()->forgetInstance(CollectorRegistry::class);
});

it('has a none source for a recently active party that never reported', function () {
    $party = Party::factory()->create();
    UpcomingSong::factory()->for($party)->create();
    Cache::forget('metrics:player-gauges');

    expect(PlayerGauges::samples('by_player'))->toContain([1, ['none']])
        ->and(PlayerGauges::samples('last_report'))->toBe([]);
});
