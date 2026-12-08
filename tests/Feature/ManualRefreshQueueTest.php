<?php

use App\Jobs\RefreshPartyPlayback;
use App\Models\Party;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

function manualRefreshState(int $progressMs, CarbonImmutable $sampledAt): PlaybackState
{
    return new PlaybackState(true, 'A', null, 200000, $progressMs, $sampledAt, false, 'off', 'dev', 'Dev', PlaybackSource::Polling);
}

function refreshSentRequest(Party $party, string $trackId): UpcomingSong
{
    return UpcomingSong::factory()->for($party)->for(Song::factory()->create(['provider_id' => 'fake', 'provider_track_id' => $trackId]))->create(['queued_at' => now()->subSeconds(30)]);
}

beforeEach(function () {
    Cache::flush();
    app()->forgetInstance(FakeMusicProvider::class);
    $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'poll' => true, 'weighted' => false]);
    $this->provider = app(FakeMusicProvider::class);
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->create(['queued_at' => null]);
});

it('runs the queue check on a manual refresh even inside the full-queue skip window', function () {
    $start = CarbonImmutable::now();
    app(PlaybackStatus::class)->remember($this->party, manualRefreshState(1000, $start));
    $this->party->forceFill(['playback_source' => PlaybackSource::Polling, 'playback_received_at' => now()])->save();
    Cache::put("party-queue-full:{$this->party->id}", true, 5);
    $this->provider->withPlayback(manualRefreshState(3000, $start->addSeconds(2)))->withQueueDepth(1);

    new RefreshPartyPlayback($this->party->fresh())->handle(app(PlaybackSync::class));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(1);
});

it('trusts its own provider read over a just-sent track on a manual refresh', function () {
    $removed = refreshSentRequest($this->party, 'GONE');
    Cache::put("party.{$this->party->id}.queue-in-flight", ['GONE'], 120);
    $this->provider->withPlayback(manualRefreshState(30000, CarbonImmutable::now()))->withQueueDepth(0)->withHeldTracks(['A']);

    new RefreshPartyPlayback($this->party->fresh())->handle(app(PlaybackSync::class));

    expect($removed->fresh())->toBeNull()
        ->and($this->provider->sentToPlayer())->toHaveCount(1)
        ->and(Cache::get("party.{$this->party->id}.queue-in-flight"))->not->toContain('GONE');
});

it('keeps covering a just-sent track on a routine poll', function () {
    $sent = refreshSentRequest($this->party, 'SENT');
    Cache::put("party.{$this->party->id}.queue-in-flight", ['SENT'], 120);
    $this->provider->withPlayback(manualRefreshState(30000, CarbonImmutable::now()))->withQueueDepth(0)->withHeldTracks(['A']);

    app(PlaybackSync::class)->sync($this->party->fresh());

    expect($sent->fresh())->not->toBeNull()
        ->and($this->provider->sentToPlayer())->toBe([]);
});
