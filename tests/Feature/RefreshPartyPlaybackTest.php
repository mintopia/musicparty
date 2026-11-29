<?php

use App\Exceptions\PartyRelinkRequiredException;
use App\Jobs\PartyUpdate;
use App\Jobs\RefreshPartyPlayback;
use App\Models\Party;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Playback\PartyDashboardCache;
use App\Services\PlaybackSync;
use App\Services\Spotify\SpotifyBackoffException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Support/DashboardFixtures.php';

function refreshState(string $trackId, PlaybackSource $source = PlaybackSource::Polling, bool $playing = true): PlaybackState
{
    return new PlaybackState($playing, $trackId, null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'device1', 'Speaker', $source);
}

function refreshJobMock(): Job
{
    return Mockery::mock(Job::class)->shouldIgnoreMissing();
}

beforeEach(function () {
    $this->freezeTime();
    $this->fake = dashboardFake();
    $this->party = dashboardParty(['poll' => true]);
    $this->trackA = dashboardRequest($this->party)->song->provider_track_id;
    $this->trackB = dashboardRequest($this->party)->song->provider_track_id;
    $this->url = route('api.v1.parties.playback.refresh', $this->party);
    Sanctum::actingAs($this->party->user);
});

it('queues one refresh on the partyupdates queue and answers 202', function () {
    Queue::fake();

    $this->postJson($this->url)->assertStatus(202)->assertExactJson(['status' => 'queued']);

    Queue::assertPushedOn('partyupdates', RefreshPartyPlayback::class);
    Queue::assertNotPushed(PartyUpdate::class);
});

it('lets moderators refresh and keeps everyone else out', function (string $role, int $status) {
    Queue::fake();
    Sanctum::actingAs(dashboardUser($this->party, $role));

    $this->postJson($this->url)->assertStatus($status);
    $status === 202 ? Queue::assertPushed(RefreshPartyPlayback::class) : Queue::assertNothingPushed();
})->with([['moderator', 202], ['vip', 403], ['user', 403]]);

it('rejects guests', function () {
    Queue::fake();
    $this->app['auth']->forgetGuards();

    $this->postJson($this->url)->assertUnauthorized();
    Queue::assertNothingPushed();
});

it('answers 409 relink_required without queueing when the link must be renewed', function () {
    Queue::fake();
    $this->fake->withRelinkRequired();

    $this->postJson($this->url)->assertStatus(409)->assertJsonPath('code', 'relink_required');
    Queue::assertNothingPushed();
});

it('shares the playback rate limiter', function () {
    Queue::fake();
    expect(Route::getRoutes()->getByName('api.v1.parties.playback.refresh')->gatherMiddleware())->toContain('throttle:playback');

    foreach (range(1, 30) as $_) {
        $this->postJson($this->url)->assertStatus(202);
    }
    $this->postJson($this->url)->assertStatus(429);
});

it('performs one forced sync, clears the dashboard cache and schedules no follow-up poll', function () {
    Bus::fake([PartyUpdate::class]);
    $this->fake->withPlayback(refreshState($this->trackA));
    Cache::put(PartyDashboardCache::playbackKey($this->party), 'stale', 60);

    (new RefreshPartyPlayback($this->party->fresh()))->handle(app(PlaybackSync::class));

    expect($this->fake->callsTo('currentPlayback'))->toHaveCount(1)
        ->and(Cache::has(PartyDashboardCache::playbackKey($this->party)))->toBeFalse();
    Bus::assertNotDispatched(PartyUpdate::class);
});

it('overrides a fresh pushed source and the debounce, and the pushed player takes back over with its next frame', function () {
    $sync = app(PlaybackSync::class);
    $sync->apply($this->party, refreshState($this->trackA, PlaybackSource::WebPlayer));
    $this->party->forceFill(['last_updated_at' => now()])->saveQuietly();
    Cache::put($this->party->debounceKey(), true, 60);
    expect($this->party->fresh()->hasFreshPushedPlayback())->toBeTrue();

    $this->fake->withPlayback(refreshState($this->trackB, PlaybackSource::Polling, false));
    $sync->sync($this->party->fresh(), force: true);

    $overridden = $this->party->fresh();
    expect($this->fake->callsTo('currentPlayback'))->toHaveCount(1)
        ->and($overridden->playback_source)->toBe(PlaybackSource::Polling)
        ->and($overridden->song->provider_track_id)->toBe($this->trackB);

    $sync->apply($overridden, refreshState($this->trackA, PlaybackSource::WebPlayer));
    expect($this->party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('still skips a fresh pushed source and the debounce when not forced', function () {
    $sync = app(PlaybackSync::class);
    $sync->apply($this->party, refreshState($this->trackA, PlaybackSource::WebPlayer));
    $this->fake->withPlayback(refreshState($this->trackB));

    $sync->sync($this->party->fresh());
    expect($this->fake->callsTo('currentPlayback'))->toBeEmpty();

    $this->party->forceFill(['playback_source' => null, 'playback_received_at' => null])->saveQuietly();
    Cache::put($this->party->debounceKey(), true, 60);
    $sync->sync($this->party->fresh());
    expect($this->fake->callsTo('currentPlayback'))->toBeEmpty();

    $sync->sync($this->party->fresh(), force: true);
    expect($this->fake->callsTo('currentPlayback'))->toHaveCount(1);
});

it('does not poll when the link needs renewing, even forced', function () {
    $this->fake->withRelinkRequired();

    app(PlaybackSync::class)->sync($this->party->fresh(), force: true);

    expect($this->fake->callsTo('currentPlayback'))->toBeEmpty();
});

it('releases for Retry-After on backoff and abandons quietly when relink is required', function () {
    $queueJob = refreshJobMock();
    $queueJob->shouldReceive('release')->once()->with(7);
    $sync = Mockery::mock(PlaybackSync::class);
    $sync->shouldReceive('sync')->andThrow(new SpotifyBackoffException(7));
    $job = new RefreshPartyPlayback($this->party);
    $job->setJob($queueJob);
    $job->handle($sync);

    $relinkJob = refreshJobMock();
    $relinkJob->shouldNotReceive('release');
    $sync = Mockery::mock(PlaybackSync::class);
    $sync->shouldReceive('sync')->andThrow(new PartyRelinkRequiredException);
    $job = new RefreshPartyPlayback($this->party);
    $job->setJob($relinkJob);
    $job->handle($sync);
});

it('releases for 2s when another sync holds the lock', function () {
    $queueJob = refreshJobMock();
    $queueJob->shouldReceive('release')->once()->with(2);
    $sync = Mockery::mock(PlaybackSync::class);
    $sync->shouldReceive('sync')->andReturn(false);
    $job = new RefreshPartyPlayback($this->party);
    $job->setJob($queueJob);

    $job->handle($sync);
});

it('is unique per party for ten seconds', function () {
    $job = new RefreshPartyPlayback($this->party);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe((string) $this->party->id)
        ->and((new RefreshPartyPlayback(Party::factory()->create()))->uniqueId())->not->toBe($job->uniqueId())
        ->and($job->uniqueFor)->toBe(10);

    Queue::fake();
    Cache::flush();
    RefreshPartyPlayback::dispatch($this->party);
    RefreshPartyPlayback::dispatch($this->party);
    Queue::assertPushed(RefreshPartyPlayback::class, 1);
});

it('party:updatestate queues the refresh by default', function () {
    Queue::fake();

    $this->artisan('party:updatestate', ['code' => $this->party->code])->expectsOutputToContain('queued')->assertSuccessful();

    Queue::assertPushedOn('partyupdates', RefreshPartyPlayback::class);
});

it('party:updatestate --sync runs the update inline', function () {
    $this->fake->withPlayback(refreshState($this->trackA));

    $this->artisan('party:updatestate', ['code' => $this->party->code, '--sync' => true])->expectsOutputToContain('updated')->assertSuccessful();

    expect($this->fake->callsTo('currentPlayback'))->toHaveCount(1);
});

it('party:updatestate fails for an unknown code', function () {
    Queue::fake();

    $this->artisan('party:updatestate', ['code' => 'NOPE00'])->expectsOutputToContain('Unable to find party with code NOPE00')->assertFailed();

    Queue::assertNothingPushed();
});
