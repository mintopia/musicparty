<?php

use App\Enums\ScheduleFrequency;
use App\Events\Party\PlayerCommand;
use App\Jobs\PartyUpdate;
use App\Models\AiReview;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\SocialProvider;
use App\Models\User;
use App\Mods\ModScheduler;
use App\Services\Music\Data\Device;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use App\Services\Spotify\SpotifyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\Support\FakeFallbackPlaylist;
use Tests\Support\FakeSpotify;

/**
 * @return array<string, Illuminate\Console\Scheduling\Event>
 */
function scheduledEvents(): array
{
    $events = [];
    foreach (app(Schedule::class)->events() as $event) {
        $key = $event->command !== null
            ? trim(preg_replace('/^.*artisan[\'"]?\s+/', '', $event->command))
            : $event->description;
        $events[$key] = $event;
    }

    return $events;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function activeParty(array $attributes = []): Party
{
    $party = Party::factory()->create(['active' => false]);
    $party->forceFill(array_merge(['active' => true, 'poll' => true], $attributes))->saveQuietly();

    return $party->fresh();
}

dataset('scheduled entries', [
    'sanctum prune' => ['sanctum:prune-expired --hours=24', '0 0 * * *'],
    'ai review prune' => ['model:prune --model='.escapeshellarg(AiReview::class), '0 0 * * *'],
    'party fallback' => ['party:fallback', '* * * * *'],
    'party force' => ['party:force', '* * * * *'],
    'context playlist' => ['party:contextplaylist', '*/15 * * * *'],
    'refresh tokens' => ['party:refreshaccesstokens', '* * * * *'],
    'minute mods' => ['mods:minute', '* * * * *'],
    'hour mods' => ['mods:hour', '0 * * * *'],
    'day mods' => ['mods:day', '0 0 * * *'],
    'scheduler heartbeat' => ['admin:scheduler-heartbeat', '* * * * *'],
    'failed job prune' => ['queue:prune-failed --hours=168', '0 0 * * *'],
    'horizon snapshot' => ['horizon:snapshot', '*/5 * * * *'],
    'problem monitor' => ['party:problems', '* * * * *'],
    'artwork prune' => ['artwork:prune', '0 0 * * *'],
]);

it('registers every scheduled entry with its frequency and onOneServer', function (string $key, string $expression) {
    $events = scheduledEvents();

    expect($events)->toHaveKey($key);
    $event = $events[$key];
    expect($event->expression)->toBe($expression)->and($event->onOneServer)->toBeTrue();
})->with('scheduled entries');

it('registers exactly the known scheduled entries', function () {
    expect(array_keys(scheduledEvents()))->toEqualCanonicalizing([
        'sanctum:prune-expired --hours=24', 'model:prune --model='.escapeshellarg(AiReview::class), 'party:fallback', 'party:force', 'party:contextplaylist',
        'party:refreshaccesstokens', 'mods:minute', 'mods:hour', 'mods:day', 'admin:scheduler-heartbeat',
        'queue:prune-failed --hours=168', 'horizon:snapshot', 'party:problems', 'artwork:prune',
    ]);
});

it('runs the mod scheduler for the matching frequency from each mod entry', function (string $key, ScheduleFrequency $frequency) {
    $scheduler = Mockery::mock(ModScheduler::class);
    $scheduler->shouldReceive('run')->once()->with($frequency);
    app()->instance(ModScheduler::class, $scheduler);

    scheduledEvents()[$key]->run(app());
})->with([
    'minute' => ['mods:minute', ScheduleFrequency::Minute],
    'hour' => ['mods:hour', ScheduleFrequency::Hour],
    'day' => ['mods:day', ScheduleFrequency::Day],
]);

it('party:fallback dispatches updates for active polling parties never updated or older than 90 seconds', function () {
    Queue::fake();
    $never = activeParty(['last_updated_at' => null]);
    $stale = activeParty(['last_updated_at' => now()->subSeconds(91)]);
    activeParty(['last_updated_at' => now()->subSeconds(30)]);
    activeParty(['active' => false, 'last_updated_at' => null]);
    activeParty(['poll' => false, 'last_updated_at' => null]);

    $this->artisan('party:fallback')->assertSuccessful();

    Queue::assertPushed(PartyUpdate::class, 2);
    $pushed = Queue::pushed(PartyUpdate::class)->map(fn (PartyUpdate $job) => new ReflectionProperty($job, 'party')->getValue($job)->id);
    expect($pushed->all())->toEqualCanonicalizing([$never->id, $stale->id]);
});

it('party:fallback dispatches nothing when no party is overdue', function () {
    Queue::fake();

    $this->artisan('party:fallback')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('party:force fails for an unknown code', function () {
    $this->artisan('party:force', ['code' => 'NOPE00'])
        ->expectsOutputToContain('Unable to find suitable party with code NOPE00')
        ->assertFailed();
});

it('party:force fails for a valid code whose party is ineligible', function () {
    $party = activeParty(['poll' => true, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20)]);

    $this->artisan('party:force', ['code' => $party->code])
        ->expectsOutputToContain("Unable to find suitable party with code {$party->code}")
        ->assertFailed();
});

it('party:force starts a forced party whose device is online and stamps last_updated_at (E5 R2)', function () {
    FakeSpotify::install();
    $fake = FakeFallbackPlaylist::seed(['bk1'], 'backup')->withDevices([new Device('dev1', 'Dev One', 'Speaker', true)]);
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'backup_playlist_id' => 'backup', 'last_updated_at' => now()->subMinutes(20)]);

    $this->artisan('party:force')
        ->expectsOutputToContain('Device is online, starting party')
        ->assertSuccessful();

    expect($party->fresh()->last_updated_at->gt(now()->subMinute()))->toBeTrue();
});

it('party:force falls back to the transport play for a fresh Encore with no known Connect device', function () {
    Event::fake([PlayerCommand::class]);
    app(FakeMusicProvider::class)->withoutActiveDevice();
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20), 'playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()]);

    $this->artisan('party:force', ['code' => $party->code])->assertSuccessful();

    Event::assertDispatched(PlayerCommand::class, fn (PlayerCommand $e) => $e->player === PlaybackSource::Encore && $e->command === ['type' => 'play']);
});

it('party:force leaves a pushed Player that already holds a paused track alone', function () {
    Event::fake([PlayerCommand::class]);
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20), 'playback_source' => PlaybackSource::WebPlayer, 'playback_received_at' => now()]);
    app(PlaybackStatus::class)->remember($party, new PlaybackState(false, 'A', null, 200000, 5000, CarbonImmutable::now(), false, 'off', 'dev1', 'Web', PlaybackSource::WebPlayer));

    $this->artisan('party:force', ['code' => $party->code])->assertSuccessful();

    Event::assertNotDispatched(PlayerCommand::class);
});

it('party:force resumes a fresh Web Player on its own Connect device without a transport command', function () {
    Event::fake([PlayerCommand::class]);
    $fake = app(FakeMusicProvider::class)->withoutActiveDevice();
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20), 'playback_source' => PlaybackSource::WebPlayer, 'playback_received_at' => now()]);

    $this->artisan('party:force', ['code' => $party->code])->assertSuccessful();

    expect($fake->callsTo('transferPlayback'))->toBe([['dev1']])
        ->and(array_last($fake->callsTo('play'))[0])->toBe('dev1');
    Event::assertNotDispatched(PlayerCommand::class);
});

it('party:force resumes a fresh Encore on its known Connect device like the Web Player', function () {
    Event::fake([PlayerCommand::class]);
    $fake = app(FakeMusicProvider::class)->withoutActiveDevice();
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'recent_device_id' => 'encore-dev', 'last_updated_at' => now()->subMinutes(20), 'playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()]);

    $this->artisan('party:force', ['code' => $party->code])->assertSuccessful();

    expect($fake->callsTo('transferPlayback'))->toBe([['encore-dev']])
        ->and(array_last($fake->callsTo('play'))[0])->toBe('encore-dev');
    Event::assertNotDispatched(PlayerCommand::class);
});

it('party:force skips a party whose creator has no linked Spotify account', function () {
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20)]);
    $party->user->accounts()->delete();

    $this->artisan('party:force')->expectsOutputToContain('Creator has no linked Spotify account')->assertSuccessful();

    expect($party->fresh()->last_updated_at->lt(now()->subMinutes(15)))->toBeTrue();
});

it('party:force keeps processing healthy parties after one fails', function () {
    Log::spy();
    $failing = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(30)]);
    $healthy = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20)]);
    $sync = Mockery::mock(PlaybackSync::class);
    $sync->shouldReceive('sync')->once()->with(Mockery::on(fn (Party $p) => $p->is($failing)))->andThrow(new RuntimeException('boom'));
    $sync->shouldReceive('sync')->once()->with(Mockery::on(fn (Party $p) => $p->is($healthy)));
    app()->instance(PlaybackSync::class, $sync);
    app(FakeMusicProvider::class)->withDevices([new Device('dev1', 'Dev One', 'Speaker', true)]);

    $this->artisan('party:force')->assertSuccessful();

    Log::shouldHaveReceived('warning')->once();
});

it('party:force skips a party whose device is offline', function () {
    app(FakeMusicProvider::class)->withDevices([new Device('other', 'Other', 'Speaker', true)]);
    $party = activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(20)]);
    $before = $party->last_updated_at;

    $this->artisan('party:force')->doesntExpectOutputToContain('Device is online')->assertSuccessful();

    expect($party->fresh()->last_updated_at->equalTo($before))->toBeTrue();
});

it('party:force ignores polling, unforced, inactive, deviceless and recently updated parties', function () {
    app(FakeMusicProvider::class)->withDevices([new Device('dev1', 'Dev One', 'Speaker', true)]);
    $old = now()->subMinutes(20);
    activeParty(['poll' => true, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => $old]);
    activeParty(['poll' => false, 'force' => false, 'device_id' => 'dev1', 'last_updated_at' => $old]);
    activeParty(['poll' => false, 'force' => true, 'active' => false, 'device_id' => 'dev1', 'last_updated_at' => $old]);
    activeParty(['poll' => false, 'force' => true, 'device_id' => null, 'last_updated_at' => $old]);
    activeParty(['poll' => false, 'force' => true, 'device_id' => 'dev1', 'last_updated_at' => now()->subMinutes(5)]);

    $this->artisan('party:force')->doesntExpectOutputToContain('Checking to see if we can play')->assertSuccessful();
});

it('party:force with a code processes only that party', function () {
    FakeSpotify::install();
    $fake = FakeFallbackPlaylist::seed(['bk1'], 'backup')->withDevices([new Device('dev1', 'Dev One', 'Speaker', true)]);
    $attributes = ['poll' => false, 'force' => true, 'device_id' => 'dev1', 'backup_playlist_id' => 'backup', 'last_updated_at' => now()->subMinutes(20)];
    $target = activeParty($attributes);
    $other = activeParty($attributes);

    $this->artisan('party:force', ['code' => $target->code])->assertSuccessful();

    expect($target->fresh()->last_updated_at->gt(now()->subMinute()))->toBeTrue()
        ->and($other->fresh()->last_updated_at->lt(now()->subMinutes(15)))->toBeTrue();
});

it('party:refreshaccesstokens reports when there is no spotify provider', function () {
    $this->artisan('party:refreshaccesstokens')
        ->expectsOutput('No spotify provider found')
        ->assertSuccessful();
});

it('party:refreshaccesstokens refreshes expiring spotify accounts lazily via the SpotifyGateway, which owns the refresh lock, and ignores the result (E5 R5, R6)', function () {
    $provider = SocialProvider::factory()->create(['code' => 'spotify']);
    $expiring = User::factory()->create();
    $fresh = User::factory()->create();
    LinkedAccount::factory()->create(['user_id' => $expiring->id, 'social_provider_id' => $provider->id, 'access_token_expires_at' => now()->addMinutes(3)]);
    LinkedAccount::factory()->create(['user_id' => $fresh->id, 'social_provider_id' => $provider->id, 'access_token_expires_at' => now()->addMinutes(10)]);
    activeParty(['user_id' => $expiring->id]);
    activeParty(['user_id' => $fresh->id]);

    $refreshed = [];
    $this->mock(SpotifyGateway::class, function (MockInterface $mock) use (&$refreshed) {
        $mock->shouldReceive('client')->andReturnUsing(function (User $user) use (&$refreshed) {
            $refreshed[] = $user->id;

            return null;
        });
    });

    $this->artisan('party:refreshaccesstokens')->assertSuccessful();

    expect($refreshed)->toBe([$expiring->id]);
});

it('party:refreshaccesstokens skips expiring accounts that do not host an active party', function () {
    $provider = SocialProvider::factory()->create(['code' => 'spotify']);
    $guest = User::factory()->create();
    $idleHost = User::factory()->create();
    foreach ([$guest, $idleHost] as $user) {
        LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $provider->id, 'access_token_expires_at' => now()->addMinutes(1)]);
    }
    activeParty(['user_id' => $idleHost->id, 'active' => false]);

    $this->mock(SpotifyGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('client'));

    $this->artisan('party:refreshaccesstokens')->assertSuccessful();
});

it('does not register party:check (E5 R12)', function () {
    expect(array_keys(Artisan::all()))->not->toContain('party:check');
});

it('lets the party owner manage the party and not a stranger (E5 R13)', function () {
    $party = Party::factory()->create();
    $owner = $party->user;
    $stranger = User::factory()->create();

    expect($party->canBeManagedBy($owner))->toBeTrue()
        ->and($party->canBeManagedBy($stranger))->toBeFalse()
        ->and($party->canBeManagedBy(null))->toBeFalse();
});
