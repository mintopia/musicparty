<?php

use App\Jobs\PartyUpdate;
use App\Models\Party;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Services\Music\Data\Device;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Music\MusicProviderFactory;
use App\Services\Music\Spotify\SpotifyMapper;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeSpotify;

beforeEach(function () {
    Cache::flush();
    $this->fake = FakeSpotify::install();
    $this->party = Party::factory()->create(['active' => true, 'poll' => true, 'backup_playlist_id' => 'BACKUP']);
    $this->party->forceFill(['last_updated_at' => now()->subMinute()])->saveQuietly();
    $this->provider = app(FakeMusicProvider::class);
});

it('skips the sync when another caller holds the per-Party lock', function () {
    $lock = Cache::lock("party-sync:{$this->party->id}", 30);
    expect($lock->get())->toBeTrue();

    expect(app(PlaybackSync::class)->sync($this->party))->toBeFalse()
        ->and($this->provider->callsTo('currentPlayback'))->toBe([]);

    $lock->release();
    expect(app(PlaybackSync::class)->sync($this->party))->toBeTrue()
        ->and($this->provider->callsTo('currentPlayback'))->not->toBe([]);
});

it('runs the sync when overlap prevention is disabled', function () {
    config(['musicparty.prevent_overlapping_updates' => false]);
    Cache::lock("party-sync:{$this->party->id}", 30)->get();

    expect(app(PlaybackSync::class)->sync($this->party))->toBeTrue();
});

it('releases the lock after a sync', function () {
    app(PlaybackSync::class)->sync($this->party);

    expect(Cache::lock("party-sync:{$this->party->id}", 30)->get())->toBeTrue();
});

it('releases a queued job back onto the queue while the lock is held', function () {
    Cache::lock("party-sync:{$this->party->id}", 30)->get();

    $job = new PartyUpdate($this->party);
    $queueJob = Mockery::mock(Job::class)->shouldIgnoreMissing();
    $queueJob->shouldReceive('release')->once()->with(2);
    $job->setJob($queueJob);
    $job->handle();

    expect($this->provider->callsTo('currentPlayback'))->toBe([]);
});

it('records the attempt time and releases the lock when a sync throws', function () {
    $this->provider->failingQueueDepthWith(new RuntimeException('boom'));
    $before = $this->party->last_updated_at;
    $party = Party::findOrFail($this->party->id);

    expect(fn () => app(PlaybackSync::class)->sync($party))->toThrow(RuntimeException::class);

    expect($this->party->fresh()->last_updated_at->gt($before))->toBeTrue()
        ->and(Cache::lock("party-sync:{$this->party->id}", 30)->get())->toBeTrue();
});

it('records the attempt time when a provider call throws at any step', function (string $failingCall) {
    $party = $this->party;
    $party->forceFill(['force' => true, 'device_id' => 'dev1'])->saveQuietly();
    $fake = new class($failingCall) extends FakeMusicProvider
    {
        public function __construct(private string $failingCall)
        {
            parent::__construct();
        }

        public function currentPlayback(): ?PlaybackState
        {
            $this->failIf('currentPlayback');

            return in_array($this->failingCall, ['play', 'devices'], true) ? null : new PlaybackState(true, 'T1', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev1', 'Dev', PlaybackSource::Polling);
        }

        public function devices(): array
        {
            $this->failIf('devices');

            return [new Device('dev1', 'Dev', 'Speaker', true)];
        }

        public function play(?string $deviceId = null, ?Track $track = null, int $positionMs = 0): void
        {
            $this->failIf('play');
        }

        public function getTrack(string $id): ?Track
        {
            $this->failIf('getTrack');

            return null;
        }

        private function failIf(string $call): void
        {
            if ($this->failingCall === $call) {
                throw new RuntimeException($call);
            }
        }
    };
    app()->forgetInstance(FakeMusicProvider::class);
    app()->scoped(FakeMusicProvider::class, fn () => $fake);
    $before = $party->last_updated_at;

    expect(fn () => app(PlaybackSync::class)->sync(Party::findOrFail($party->id)))->toThrow(RuntimeException::class, $failingCall);

    expect($party->fresh()->last_updated_at->gt($before))->toBeTrue();
})->with(['current playback' => 'currentPlayback', 'device list' => 'devices', 'force playback' => 'play', 'track lookup' => 'getTrack']);

it('records the attempt time when the relink check throws', function () {
    $party = Party::findOrFail($this->party->id);
    $factory = Mockery::mock(MusicProviderFactory::class);
    $factory->shouldReceive('partyNeedsRelink')->andThrow(new RuntimeException('relink'));
    app()->instance(MusicProviderFactory::class, $factory);
    $before = $this->party->last_updated_at;

    expect(fn () => app(PlaybackSync::class)->sync($party))->toThrow(RuntimeException::class, 'relink');

    expect($this->party->fresh()->last_updated_at->gt($before))->toBeTrue();
});

it('records the attempt time for an inactive Party so the debounce holds', function () {
    $this->party->forceFill(['active' => false])->saveQuietly();
    $before = $this->party->last_updated_at;

    expect(app(PlaybackSync::class)->sync(Party::findOrFail($this->party->id)))->toBeTrue();

    expect($this->party->fresh()->last_updated_at->gt($before))->toBeTrue();

    $calls = count($this->provider->callsTo('currentPlayback'));
    app(PlaybackSync::class)->sync(Party::findOrFail($this->party->id));
    expect($this->provider->callsTo('currentPlayback'))->toHaveCount($calls);
});

it('sends exactly one track when a concurrent sync races the Send to Player', function () {
    $user = $this->party->user;
    $song = Song::fromTrack(SpotifyMapper::track(FakeSpotify::track('raced')));
    $upcoming = new UpcomingSong;
    $upcoming->party()->associate($this->party);
    $upcoming->song()->associate($song);
    $upcoming->score = 5;
    $upcoming->save();

    $racer = Party::findOrFail($this->party->id);
    $racerResults = [];
    $fake = new class($racer, $racerResults) extends FakeMusicProvider
    {
        public function __construct(private Party $racer, public array &$racerResults)
        {
            parent::__construct();
        }

        public function sendToPlayer(Track $track): void
        {
            $this->racerResults[] = app(PlaybackSync::class)->sync($this->racer);
            parent::sendToPlayer($track);
        }
    };
    app()->forgetInstance(FakeMusicProvider::class);
    app()->scoped(FakeMusicProvider::class, fn () => $fake);

    expect(app(PlaybackSync::class)->sync(Party::findOrFail($this->party->id)))->toBeTrue();

    expect($fake->callsTo('sendToPlayer'))->toHaveCount(1)
        ->and($racerResults)->toBe([false])
        ->and($upcoming->fresh()->queued_at)->not->toBeNull();

    Party::findOrFail($this->party->id)->forceFill(['last_updated_at' => now()->subMinute()])->saveQuietly();
    expect(app(PlaybackSync::class)->sync(Party::findOrFail($this->party->id)))->toBeTrue()
        ->and($fake->callsTo('sendToPlayer'))->toHaveCount(1);
});

it('declares bounded retries with exponential backoff', function () {
    $job = new PartyUpdate($this->party);

    expect($job->maxExceptions)->toBeGreaterThan(1)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->getTimestamp())
        ->and($job->backoff())->toBe([2, 5, 15, 30])
        ->and(config('horizon.defaults.supervisor-1.tries'))->toBeGreaterThan(1);
});

it('succeeds on retry after a transient failure because the lock was released', function () {
    $this->provider->failingQueueDepthWith(new RuntimeException('transient'));

    expect(fn () => new PartyUpdate(Party::findOrFail($this->party->id))->handle())
        ->toThrow(RuntimeException::class);

    $this->provider->failingQueueDepthWith(null);
    $this->party->forceFill(['last_updated_at' => now()->subMinute()])->saveQuietly();
    new PartyUpdate(Party::findOrFail($this->party->id))->handle();

    expect(Cache::lock("party-sync:{$this->party->id}", 30)->get())->toBeTrue();
});

it('releases a retry back to the queue while a sync holds the lock', function () {
    $lock = Cache::lock("party-sync:{$this->party->id}", 30);
    $lock->get();

    $queueJob = Mockery::mock(Job::class)->shouldIgnoreMissing();
    $queueJob->shouldReceive('release')->once()->with(2);
    $job = new PartyUpdate($this->party)->setJob($queueJob);
    $job->handle();

    expect($this->provider->callsTo('currentPlayback'))->toBe([]);
});

it('lets a killed job lock expire within the short TTL so the next sync proceeds', function () {
    Cache::lock("party-sync:{$this->party->id}", PlaybackSync::LOCK_SECONDS)->get();
    expect(app(PlaybackSync::class)->sync($this->party))->toBeFalse();

    $this->travel(PlaybackSync::LOCK_SECONDS + 1)->seconds();

    expect(app(PlaybackSync::class)->sync($this->party))->toBeTrue();
});

it('refreshes the lock TTL while a sync runs', function () {
    $sync = app(PlaybackSync::class);
    $key = "party-sync:{$this->party->id}";

    $sync->withLock($this->party, function () use ($sync, $key) {
        $this->travel(PlaybackSync::LOCK_SECONDS - 1)->seconds();
        expect($sync->refreshLock())->toBeTrue();
        $this->travel(PlaybackSync::LOCK_SECONDS - 1)->seconds();

        expect(Cache::lock($key, 5)->get())->toBeFalse();
    });
});

it('does not refresh a lock that expired and was taken by another owner', function () {
    $sync = app(PlaybackSync::class);
    $key = "party-sync:{$this->party->id}";

    $sync->withLock($this->party, function () use ($sync, $key) {
        $this->travel(PlaybackSync::LOCK_SECONDS + 1)->seconds();
        $thief = Cache::lock($key, 60);
        expect($thief->get())->toBeTrue()
            ->and($sync->refreshLock())->toBeFalse()
            ->and($thief->isOwnedByCurrentProcess())->toBeTrue();
    });
});
