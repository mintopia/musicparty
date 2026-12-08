<?php

use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Services\FallbackPlaylist;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Music\MusicProviderFactory;
use App\Services\PlaybackStatus;
use App\Services\QueueSelector;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * @param  list<string>|null  $upcoming
 */
function depthState(PlaybackSource $source, string $trackId = 'T1', ?array $upcoming = null): PlaybackState
{
    return new PlaybackState(true, $trackId, null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev', 'Dev', $source, $upcoming);
}

function depthRun(Party $party, PlaybackState $state): void
{
    app(PlaybackStatus::class)->remember($party, $state);
    $selector = new QueueSelector(app(MusicProviderFactory::class), Mockery::mock(FallbackPlaylist::class)->shouldIgnoreMissing());
    $selector->run($party);
}

beforeEach(function () {
    Cache::flush();
    app()->forgetInstance(FakeMusicProvider::class);
    $this->party = Party::factory()->create(['active' => true, 'weighted' => false]);
    $this->provider = app(FakeMusicProvider::class)->withQueueDepth(0);
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);
});

function activateEncore(Party $party): void
{
    $party->forceFill(['playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()])->save();
}

it('takes the queue depth from a pushed state instead of reading the provider queue', function () {
    activateEncore($this->party);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', ['X1']));

    expect($this->provider->callsTo('queueDepth'))->toBe([])
        ->and($this->provider->sentToPlayer())->toBe([]);
});

it('reads the provider queue on every update, even while it holds a track', function () {
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(3);
});

it('rereads the queue when the track changed', function () {
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Polling, 'T1'));
    depthRun($this->party, depthState(PlaybackSource::Polling, 'T2'));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(2);
});

it('keeps rereading the queue while the last known depth was zero', function () {
    UpcomingSong::query()->delete();

    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(2);
});

it('passes tracks the party already played, but not ones queued again, as padding to the provider', function () {
    $played = Song::factory()->create(['provider_track_id' => 'PLAYED']);
    $requeued = Song::factory()->create(['provider_track_id' => 'AGAIN']);
    PlayedSong::factory()->for($this->party)->for($played)->create();
    PlayedSong::factory()->for($this->party)->for($requeued)->create();
    UpcomingSong::factory()->for($this->party)->for($requeued)->create(['queued_at' => now()]);

    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth')[0])->toBe([['PLAYED']]);
});

it('queues the next request when the active Encore reports an empty queue despite stale provider padding', function () {
    activateEncore($this->party);
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect($this->provider->callsTo('queueDepth'))->toBe([])
        ->and($this->provider->sentToPlayer())->toHaveCount(1);
});

it('adds nothing when the active Encore reports one queued track', function () {
    activateEncore($this->party);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', ['X1']));

    expect($this->provider->sentToPlayer())->toBe([]);
});

it('does not count the now-playing track in a carried Encore queue', function () {
    activateEncore($this->party);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', ['T1']));

    expect($this->provider->sentToPlayer())->toHaveCount(1);
});

it('falls back to the provider queue when Encore has not reported its queue', function () {
    activateEncore($this->party);
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1'));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(1)
        ->and($this->provider->sentToPlayer())->toBe([]);
});

it('ignores an empty Encore queue when Encore is connected but not the active player', function () {
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(1)
        ->and($this->provider->sentToPlayer())->toBe([]);
});

it('round-trips a cached playback state through serialization', function (?array $upcoming) {
    $state = depthState(PlaybackSource::Encore, 'T1', $upcoming);

    expect(unserialize(serialize($state)))->toEqual($state);
})->with([
    'unreported queue' => [null],
    'empty queue' => [[]],
    'reported queue' => [['X1']],
]);

it('treats a cached playback state serialized without a queue report as unknown', function () {
    $state = depthState(PlaybackSource::Encore, 'T1', ['X1']);
    $payload = preg_replace('/s:16:"upcomingTrackIds";a:1:\{i:0;s:2:"X1";\}/', '', serialize($state));
    $payload = preg_replace('/^(O:[^:]+:"[^"]+":)(\d+)/', '${1}'.(count((array) $state) - 1), (string) $payload);

    $restored = unserialize((string) $payload);

    expect($restored->upcomingTrackIds)->toBeNull();
});

it('counts a track it just sent as queued while the active Encore still reports an empty queue', function () {
    activateEncore($this->party);
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));
    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect($this->provider->sentToPlayer())->toHaveCount(1);
});

it('queues the next request once the track it sent has become current', function () {
    activateEncore($this->party);
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));
    $sent = $this->provider->sentToPlayer()[0]->id;
    depthRun($this->party, depthState(PlaybackSource::Encore, $sent, []));

    expect($this->provider->sentToPlayer())->toHaveCount(2);
});

it('sends nothing while another worker holds the selection lock', function () {
    activateEncore($this->party);
    $lock = Cache::lock("party.{$this->party->id}.queue-select", 30);
    expect($lock->get())->toBeTrue();

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect($this->provider->sentToPlayer())->toBe([]);
});

function sentRequest(Party $party, string $trackId): UpcomingSong
{
    return UpcomingSong::factory()->for($party)->for(Song::factory()->create(['provider_track_id' => $trackId]))->create(['queued_at' => now()->subMinutes(3)]);
}

it('deletes a Sent request removed from the player and sends the next request', function () {
    $gone = sentRequest($this->party, 'GONE');
    $this->provider->withHeldTracks(['T1']);

    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect(UpcomingSong::find($gone->id))->toBeNull()
        ->and($this->provider->sentToPlayer())->toHaveCount(1);
});

it('keeps a Sent request the player still holds', function (array $held) {
    $sent = sentRequest($this->party, 'SENT');
    $this->provider->withHeldTracks($held);

    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect(UpcomingSong::find($sent->id))->not->toBeNull();
})->with([
    'playing before the state caught up' => [['SENT']],
    'still queued' => [['T1', 'SENT']],
]);

it('keeps a Sent request while the player reports no current track', function () {
    $sent = sentRequest($this->party, 'SENT');
    $this->provider->withHeldTracks(null);

    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect(UpcomingSong::find($sent->id))->not->toBeNull();
});

it('keeps a request it just sent that the player has not reported yet', function () {
    $this->provider->withHeldTracks(['T1']);

    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect(UpcomingSong::query()->whereNotNull('queued_at')->count())->toBe(1);
});

it('deletes a Sent request missing from the active Encore queue without reading the provider', function () {
    activateEncore($this->party);
    $gone = sentRequest($this->party, 'GONE');

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect(UpcomingSong::find($gone->id))->toBeNull()
        ->and($this->provider->callsTo('heldTrackIds'))->toBe([])
        ->and($this->provider->sentToPlayer())->toHaveCount(1);
});

it('keeps a Sent request the active Encore still holds', function (string $trackId, array $upcoming) {
    activateEncore($this->party);
    $sent = sentRequest($this->party, 'SENT');

    depthRun($this->party, depthState(PlaybackSource::Encore, $trackId, $upcoming));

    expect(UpcomingSong::find($sent->id))->not->toBeNull();
})->with([
    'playing' => ['SENT', []],
    'queued' => ['T1', ['SENT']],
]);

it('acts on a removal right after sending once the provider queue has shown the sent track', function () {
    $this->provider->withHeldTracks(['T1']);
    depthRun($this->party, depthState(PlaybackSource::Polling));
    $sent = $this->provider->sentToPlayer()[0]->id;
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);

    $this->provider->withQueueDepth(1)->withHeldTracks(['T1', $sent]);
    depthRun($this->party, depthState(PlaybackSource::Polling));
    $this->provider->withQueueDepth(0)->withHeldTracks(['T1']);
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect(UpcomingSong::query()->whereHas('song', fn ($query) => $query->where('provider_track_id', $sent))->exists())->toBeFalse()
        ->and($this->provider->sentToPlayer())->toHaveCount(2);
});

it('acts on a removal right after sending once Encore has reported the sent track', function () {
    activateEncore($this->party);
    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));
    $sent = $this->provider->sentToPlayer()[0]->id;
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);

    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', [$sent]));
    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', []));

    expect(UpcomingSong::query()->whereHas('song', fn ($query) => $query->where('provider_track_id', $sent))->exists())->toBeFalse()
        ->and($this->provider->sentToPlayer())->toHaveCount(2);
});
