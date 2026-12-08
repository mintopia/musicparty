<?php

use App\Events\Party\UpdatedEvent as PartyUpdatedEvent;
use App\Events\User\SpotifyAccessTokenUpdatedEvent;
use App\Events\WebPlayerTokenRefreshed;
use App\Http\Controllers\WebPlayerController;
use App\Jobs\ApplyPushedPlaybackState;
use App\Jobs\RefreshPartyPlayback;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Playback\PushedStateRouter;
use App\Services\Playback\WebPlayerStateMapper;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeSpotify;

function webPlayerFrame(array $overrides = []): array
{
    return array_merge([
        'uri' => 'fake:track:A',
        'paused' => false,
        'position' => 4200,
        'duration' => 200000,
        'timestamp' => 1_760_000_000_000,
        'shuffle' => true,
        'repeat' => 'context',
        'deviceId' => 'dev-1',
    ], $overrides);
}

function webPlayerParty(): array
{
    FakeSpotify::install();
    $party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'poll' => true, 'backup_playlist_id' => 'BACKUP']);
    Cache::flush();
    $fake = app(FakeMusicProvider::class);
    foreach (['A', 'B'] as $id) {
        $fake->withTrack(new Track('fake', $id, "Name {$id}", 200000, false, true, new AlbumRef("album-{$id}", 'Album', null), [new ArtistRef('artist1XXXXXXXXXXXXXXX', 'Artist')]));
    }

    return [$party, $fake];
}

it('maps an SDK state to a WebPlayer PlaybackState sampled at the SDK timestamp', function () {
    [$party] = webPlayerParty();

    $state = app(WebPlayerStateMapper::class)->map($party, 'client-state', webPlayerFrame());

    expect($state->source)->toBe(PlaybackSource::WebPlayer)
        ->and($state->isPlaying)->toBeTrue()
        ->and($state->trackId)->toBe('A')
        ->and($state->progressMs)->toBe(4200)
        ->and($state->durationMs)->toBe(200000)
        ->and($state->sampledAt->getTimestampMs())->toBe(1_760_000_000_000)
        ->and($state->shuffle)->toBeTrue()
        ->and($state->repeat)->toBe('context')
        ->and($state->deviceId)->toBe('dev-1');
});

it('drops frames with another event name or without a uri or timestamp', function (string $event, array $data) {
    [$party] = webPlayerParty();

    expect(app(WebPlayerStateMapper::class)->map($party, $event, $data))->toBeNull();
})->with([
    'wrong event' => ['client-other', webPlayerFrame()],
    'no uri' => ['client-state', ['timestamp' => 1, 'paused' => false]],
    'no timestamp' => ['client-state', ['uri' => 'fake:track:A']],
]);

it('routes the private webplayer channel to the mapper', function () {
    $route = app(PushedStateRouter::class)->route('private-webplayer.ABCD');

    expect($route[0])->toBeInstanceOf(WebPlayerStateMapper::class)->and($route[1])->toBe('ABCD');
});

it('applies recorded SDK states through the mapper with zero currentPlayback calls', function () {
    [$party, $fake] = webPlayerParty();
    $channel = "private-webplayer.{$party->code}";

    foreach ([['A', 1_760_000_000_000], ['B', 1_760_000_005_000]] as [$id, $timestamp]) {
        new ApplyPushedPlaybackState($channel, 'client-state', json_encode(webPlayerFrame(['uri' => "fake:track:{$id}", 'timestamp' => $timestamp])))
            ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
    }

    $fresh = $party->fresh();
    expect($fresh->playback_source)->toBe(PlaybackSource::WebPlayer)
        ->and($fresh->song?->provider_track_id)->toBe('B')
        ->and($fake->callsTo('currentPlayback'))->toBe([]);
});

it('broadcasts a refreshed token on the private webplayer channel of each Party the user hosts', function () {
    Event::fake([WebPlayerTokenRefreshed::class]);
    $host = User::factory()->create();
    $mine = Party::factory()->create(['user_id' => $host->id]);
    Party::factory()->create();

    event(new SpotifyAccessTokenUpdatedEvent($host, 'fresh-token'));

    Event::assertDispatchedTimes(WebPlayerTokenRefreshed::class, 1);
    Event::assertDispatched(WebPlayerTokenRefreshed::class, function (WebPlayerTokenRefreshed $event) use ($mine) {
        $channel = $event->broadcastOn();

        return $channel instanceof PrivateChannel
            && $channel->name === "private-webplayer.{$mine->code}"
            && $event->broadcastWith() === [];
    });
});

it('records the Played Track, tops up the Queue and broadcasts once from a Web Player state', function () {
    [$party, $fake] = webPlayerParty();
    $queued = Song::factory()->create(['provider_id' => 'fake', 'provider_track_id' => 'B']);
    $upcoming = UpcomingSong::factory()->for($party)->create(['song_id' => $queued->id, 'queued_at' => null]);
    Event::fake([PartyUpdatedEvent::class]);

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame()))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect(PlayedSong::query()->sole()->song->provider_track_id)->toBe('A')
        ->and($upcoming->fresh()->queued_at)->not->toBeNull()
        ->and($fake->callsTo('sendToPlayer'))->toHaveCount(1);
    Event::assertDispatchedTimes(PartyUpdatedEvent::class, 1);
});

it('lets a Web Player frame take over from a lapsed Encore even when its clock is behind the last applied sample', function () {
    [$party] = webPlayerParty();
    $party->forceFill([
        'playback_source' => PlaybackSource::Encore,
        'playback_received_at' => now()->subMinutes(5),
        'playback_sampled_at' => now()->addMinute(),
    ])->save();

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['timestamp' => now()->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('lets a playing Web Player frame take over from a fresh Encore even when its clock is behind', function () {
    [$party] = webPlayerParty();
    $party->forceFill([
        'playback_source' => PlaybackSource::Encore,
        'playback_received_at' => now(),
        'playback_sampled_at' => now()->addMinute(),
    ])->save();

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['timestamp' => now()->subSeconds(5)->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('ignores a paused Web Player frame while Encore is fresh', function () {
    [$party] = webPlayerParty();
    $party->forceFill([
        'playback_source' => PlaybackSource::Encore,
        'playback_received_at' => now(),
        'playback_sampled_at' => now()->subMinute(),
    ])->save();

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['paused' => true, 'timestamp' => now()->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($party->fresh()->playback_source)->toBe(PlaybackSource::Encore);
});

function applyEncoreFrame(Party $party, string $type, array $data = []): void
{
    new ApplyPushedPlaybackState("private-encore.{$party->code}", "client-{$type}", json_encode($data))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
}

function playWebPlayerThenEncore(): Party
{
    [$party] = webPlayerParty();
    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['timestamp' => now()->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
    applyEncoreFrame($party, 'auth_state', ['logged_in' => true]);

    return $party;
}

it('keeps the Web Player source when an idle Encore sends routine frames', function (string $type, array $data) {
    $party = playWebPlayerThenEncore();
    $before = $party->fresh();

    applyEncoreFrame($party, $type, $data);

    $after = $party->fresh();
    expect($after->playback_source)->toBe(PlaybackSource::WebPlayer)
        ->and($after->song?->provider_track_id)->toBe('A')
        ->and($after->playback_sampled_at->equalTo($before->playback_sampled_at))->toBeTrue();
})->with([
    'auth_state' => ['auth_state', ['logged_in' => true]],
    'queue_changed' => ['queue_changed', ['upcoming' => []]],
    'position_sync' => ['position_sync', ['position' => ['position_ms' => 9000, 'timestamp_ms' => 1_760_000_100_000]]],
    'paused playback_state' => ['playback_state', ['status' => 'paused', 'position' => ['position_ms' => 9000, 'timestamp_ms' => 1_760_000_100_000]]],
    'error' => ['error', ['message' => 'boom']],
]);

it('lets a playing Encore playback state take over from the Web Player', function () {
    $party = playWebPlayerThenEncore();

    applyEncoreFrame($party, 'playback_state', [
        'status' => 'playing',
        'position' => ['position_ms' => 1000, 'timestamp_ms' => now()->addSecond()->getTimestampMs()],
        'item' => ['uri' => 'fake:track:B', 'decorations' => ['playback' => ['duration_ms' => 200000]]],
    ]);

    $fresh = $party->fresh();
    expect($fresh->playback_source)->toBe(PlaybackSource::Encore)
        ->and($fresh->song?->provider_track_id)->toBe('B');
});

function playEncoreTrackA(Party $party): void
{
    applyEncoreFrame($party, 'playback_state', [
        'status' => 'playing',
        'position' => ['position_ms' => 1000, 'timestamp_ms' => now()->getTimestampMs()],
        'item' => ['uri' => 'fake:track:A', 'decorations' => ['playback' => ['duration_ms' => 200000]]],
    ]);
}

it('lets a playing Web Player frame take over from a playing Encore whose state is remembered with a newer clock', function () {
    [$party] = webPlayerParty();
    playEncoreTrackA($party);
    expect($party->fresh()->playback_source)->toBe(PlaybackSource::Encore);

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['timestamp' => now()->subSeconds(5)->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('does not let a leftover Encore position sync retake the source after the Web Player is activated', function () {
    [$party] = webPlayerParty();
    playEncoreTrackA($party);

    app(WebPlayerController::class)->activate($party, Request::create('/', 'POST', ['device_id' => 'dev-1']));
    applyEncoreFrame($party, 'position_sync', ['position' => ['position_ms' => 9000, 'timestamp_ms' => now()->getTimestampMs()]]);

    expect($party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('merges an Encore position sync onto the previous Encore frame', function () {
    [$party] = webPlayerParty();
    applyEncoreFrame($party, 'playback_state', [
        'status' => 'playing',
        'position' => ['position_ms' => 1000, 'timestamp_ms' => now()->subSeconds(10)->getTimestampMs()],
        'item' => ['uri' => 'fake:track:A', 'decorations' => ['playback' => ['duration_ms' => 200000]]],
    ]);
    applyEncoreFrame($party, 'position_sync', ['position' => ['position_ms' => 90000, 'timestamp_ms' => now()->getTimestampMs()]]);

    $fresh = $party->fresh();
    expect($fresh->playback_source)->toBe(PlaybackSource::Encore)
        ->and($fresh->song?->provider_track_id)->toBe('A')
        ->and(app(PlaybackStatus::class)->recall($fresh)->progressMs)->toBe(90000);
});

it('keeps the Web Player fresh from steady keepalive frames without extra broadcasts, played tracks or seeks', function (bool $paused) {
    [$party] = webPlayerParty();
    $channel = "private-webplayer.{$party->code}";
    $send = function (int $elapsedSeconds) use ($channel, $paused): void {
        new ApplyPushedPlaybackState($channel, 'client-state', json_encode(webPlayerFrame([
            'paused' => $paused,
            'timestamp' => now()->getTimestampMs(),
            'position' => 4200 + ($paused ? 0 : $elapsedSeconds * 1000),
        ])))->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
    };
    $this->travelTo(now());
    $send(0);
    Event::fake([PartyUpdatedEvent::class]);

    $fresh = [];
    foreach ([8, 16, 24, 32, 40] as $elapsed) {
        $this->travelTo(now()->addSeconds(8));
        $send($elapsed);
        $fresh[] = $party->fresh()->hasFreshPushedPlayback();
    }

    expect($fresh)->each->toBeTrue()
        ->and(PlayedSong::query()->count())->toBe(1);
    Event::assertNotDispatched(PartyUpdatedEvent::class);
})->with(['playing' => false, 'paused' => true]);

it('drops a paused Web Player frame from another device after playback moved to Polling, but accepts the transferred device and playing frames', function (bool $paused, string $deviceId, PlaybackSource $expected) {
    [$party] = webPlayerParty();
    $party->forceFill([
        'playback_source' => PlaybackSource::Polling,
        'recent_device_id' => 'speaker',
        'playback_sampled_at' => now()->subMinute(),
    ])->save();

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['paused' => $paused, 'deviceId' => $deviceId, 'timestamp' => now()->getTimestampMs()])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($party->fresh()->playback_source)->toBe($expected);
})->with([
    'paused from the web player' => [true, 'dev-1', PlaybackSource::Polling],
    'paused from the transferred device' => [true, 'speaker', PlaybackSource::WebPlayer],
    'playing from the web player' => [false, 'dev-1', PlaybackSource::WebPlayer],
]);

it('calls the provider once for a repeated unknown track id', function () {
    [$party, $fake] = webPlayerParty();
    $channel = "private-webplayer.{$party->code}";

    foreach (range(1, 3) as $i) {
        new ApplyPushedPlaybackState($channel, 'client-state', json_encode(webPlayerFrame(['uri' => 'fake:track:UNKNOWN', 'timestamp' => 1_760_000_000_000 + $i])), 1_760_000_000_000 + $i)
            ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
    }

    expect($fake->callsTo('getTrack'))->toHaveCount(1);
});

it('does not look tracks up for frames of an inactive party', function () {
    [$party, $fake] = webPlayerParty();
    $party->forceFill(['active' => false])->save();

    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['uri' => 'fake:track:UNSEEN'])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));

    expect($fake->callsTo('getTrack'))->toBe([]);
});

it('does not let the unknown-track negative cache mask polling or webhook syncs', function (PlaybackSource $source) {
    [$party, $fake] = webPlayerParty();
    Cache::put("unknown-track:{$party->provider_id}:UNKNOWN", true, 600);

    app(PlaybackSync::class)->apply($party, new PlaybackState(true, 'UNKNOWN', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev-1', null, $source));

    expect($fake->callsTo('getTrack'))->toHaveCount(1);
})->with([PlaybackSource::Polling, PlaybackSource::Webhook]);

it('maps the next track the SDK reports as the upcoming queue', function (array $frame, ?array $upcoming) {
    [$party] = webPlayerParty();

    $state = app(WebPlayerStateMapper::class)->map($party, 'client-state', webPlayerFrame($frame));

    expect($state->upcomingTrackIds)->toBe($upcoming);
})->with([
    'next track' => [['next' => 'fake:track:B'], ['B']],
    'nothing next' => [['next' => null], []],
    'older client without next' => [[], null],
]);

function webPlayerSend(Party $party, array $frame): void
{
    new ApplyPushedPlaybackState("private-webplayer.{$party->code}", 'client-state', json_encode(webPlayerFrame(['timestamp' => now()->getTimestampMs(), ...$frame])))
        ->handle(app(PushedStateRouter::class), app(PlaybackSync::class));
}

function webPlayerSent(Party $party, string $trackId): UpcomingSong
{
    $song = Song::factory()->create(['provider_id' => 'fake', 'provider_track_id' => $trackId]);

    return UpcomingSong::factory()->for($party)->create(['song_id' => $song->id, 'queued_at' => now()->subMinutes(3)]);
}

it('does not read the provider queue while the Web Player reports a next track', function () {
    [$party, $fake] = webPlayerParty();
    $fake->withQueueDepth(1);
    webPlayerSend($party, ['next' => 'fake:track:B']);
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    $reads = count($fake->callsTo('queueDepth'));

    $this->travel(8)->seconds();
    webPlayerSend($party, ['next' => 'fake:track:B', 'position' => 12200]);

    expect($fake->callsTo('queueDepth'))->toHaveCount($reads)
        ->and($fake->callsTo('heldTrackIds'))->toBe([])
        ->and($fake->callsTo('sendToPlayer'))->toBe([]);
});

it('sends the next request without reading the provider queue once the Web Player reports nothing next', function () {
    [$party, $fake] = webPlayerParty();
    $fake->withQueueDepth(1);
    webPlayerSend($party, ['next' => 'fake:track:GONE']);
    $gone = webPlayerSent($party, 'GONE');
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    $reads = count($fake->callsTo('queueDepth'));

    $this->travel(8)->seconds();
    webPlayerSend($party, ['next' => null, 'position' => 12200]);

    expect($fake->callsTo('sendToPlayer'))->toHaveCount(1)
        ->and($fake->callsTo('queueDepth'))->toHaveCount($reads)
        ->and($fake->callsTo('heldTrackIds'))->toBe([])
        ->and($gone->fresh())->not->toBeNull();
});

it('deletes a Sent request missing from the provider queue when the Web Player changes track', function () {
    [$party, $fake] = webPlayerParty();
    webPlayerSend($party, ['uri' => 'fake:track:A', 'next' => null]);
    $gone = webPlayerSent($party, 'GONE');
    $fake->withHeldTracks(['B']);

    $this->travel(8)->seconds();
    webPlayerSend($party, ['uri' => 'fake:track:B', 'next' => null, 'position' => 0]);

    expect($gone->fresh())->toBeNull();
});

it('reads the provider queue on a Web Player track change even when it reports a next track', function () {
    [$party, $fake] = webPlayerParty();
    $fake->withQueueDepth(1);
    webPlayerSend($party, ['uri' => 'fake:track:A', 'next' => 'fake:track:B']);
    $fake->withQueueDepth(0);
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    $reads = count($fake->callsTo('queueDepth'));

    $this->travel(8)->seconds();
    webPlayerSend($party, ['uri' => 'fake:track:B', 'next' => 'fake:track:STALE', 'position' => 0]);

    expect($fake->callsTo('queueDepth'))->toHaveCount($reads + 1)
        ->and($fake->callsTo('sendToPlayer'))->toHaveCount(1);
});

it('acts on a removal right after sending once the Web Player has shown the sent track next', function () {
    [$party, $fake] = webPlayerParty();
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    webPlayerSend($party, ['next' => null]);
    $sent = $fake->sentToPlayer()[0]->id;
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);

    $this->travel(2)->seconds();
    webPlayerSend($party, ['next' => "fake:track:{$sent}", 'position' => 6200]);
    $this->travel(2)->seconds();
    webPlayerSend($party, ['next' => null, 'position' => 8200]);

    expect($fake->sentToPlayer())->toHaveCount(2);
});

it('reads the provider queue on a manual refresh while the Web Player is fresh', function () {
    [$party, $fake] = webPlayerParty();
    webPlayerSend($party, ['next' => 'fake:track:B']);
    $gone = webPlayerSent($party, 'GONE');
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    $fake->withPlayback(new PlaybackState(true, 'A', null, 200000, 9000, CarbonImmutable::now(), true, 'context', 'dev-1', 'Dev', PlaybackSource::Polling))
        ->withQueueDepth(0)
        ->withHeldTracks(['A']);

    new RefreshPartyPlayback($party->fresh())->handle(app(PlaybackSync::class));

    expect($gone->fresh())->toBeNull()
        ->and($fake->callsTo('sendToPlayer'))->toHaveCount(1);
});

it('sends once while lagging Web Player frames still report nothing next after a send', function () {
    [$party, $fake] = webPlayerParty();
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);
    UpcomingSong::factory()->for($party)->create(['queued_at' => null]);

    webPlayerSend($party, ['next' => null]);
    foreach ([6200, 8200, 10200] as $position) {
        $this->travel(2)->seconds();
        webPlayerSend($party, ['next' => null, 'position' => $position]);
    }

    expect($fake->sentToPlayer())->toHaveCount(1);
});
