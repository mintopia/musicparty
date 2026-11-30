<?php

use App\Events\Party\PlayerCommand;
use App\Models\Party;
use App\Services\Dashboard\PartyPlayerControl;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Playback\EncoreConnection;
use App\Services\PlaybackControl;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeSpotify;

function inactiveEncoreParty(array $attributes = []): Party
{
    FakeSpotify::install();
    $party = Party::factory()->create(array_merge(['provider_id' => 'fake', 'active' => true, 'poll' => true], $attributes));
    Cache::flush();
    Cache::put(EncoreConnection::seenKey($party->code), true, 300);

    return $party;
}

function encoreIdleFrame(): PlaybackState
{
    return PlaybackState::idle(PlaybackSource::Encore);
}

beforeEach(fn () => $this->freezeTime());

it('does not let an idle Encore frame reclaim the source or refresh received_at', function () {
    $received = now()->subSeconds(20);
    $party = inactiveEncoreParty(['playback_source' => PlaybackSource::Polling, 'playback_received_at' => $received]);

    app(PlaybackSync::class)->apply($party, encoreIdleFrame());

    $fresh = $party->fresh();
    expect($fresh->playback_source)->toBe(PlaybackSource::Polling)
        ->and($fresh->playback_received_at->timestamp)->toBe($received->timestamp);
});

it('stops treating Encore as live once it reports idle, even while connected, so polling runs', function () {
    $party = inactiveEncoreParty(['playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()]);
    $fake = app(FakeMusicProvider::class);
    $fake->withPlayback(new PlaybackState(false, null, null, null, 0, CarbonImmutable::now(), false, 'off', null, null, PlaybackSource::Polling));

    app(PlaybackSync::class)->apply($party, encoreIdleFrame());
    $party = $party->fresh();

    expect($party->hasFreshPushedPlayback())->toBeFalse();

    $health = app(PartyPlayerControl::class)->control($party, true)['health'];
    expect($health['polling'])->toBe('on')
        ->and($health['player']['source'])->not->toBe('encore')
        ->and($health['player']['label'])->not->toBe('Encore')
        ->and($health['player']['connected'])->toBeNull();

    $party->forceFill(['last_updated_at' => null])->save();
    app(PlaybackSync::class)->sync($party->fresh());
    expect($fake->callsTo('currentPlayback'))->toHaveCount(1);
});

it('routes control commands to the Web API when Encore is connected but inactive', function () {
    Event::fake([PlayerCommand::class]);
    $party = inactiveEncoreParty(['playback_source' => PlaybackSource::Encore, 'playback_received_at' => null]);

    app(PlaybackControl::class)->perform($party, 'pause');

    Event::assertNotDispatched(PlayerCommand::class);
    expect(app(FakeMusicProvider::class)->callsTo('pause'))->toHaveCount(1);
});

it('lets an active playing Encore take over and be treated as live', function () {
    $party = inactiveEncoreParty(['playback_source' => PlaybackSource::Polling, 'playback_received_at' => now()->subSeconds(5)]);
    app(FakeMusicProvider::class)->withTrack(new Track('fake', 'A', 'Name A', 200000, false, true, new AlbumRef('al', 'Album', null), [new ArtistRef('ar', 'Artist')]));

    app(PlaybackSync::class)->apply($party, new PlaybackState(true, 'A', null, 200000, 1000, CarbonImmutable::now(), false, 'off', null, null, PlaybackSource::Encore));
    $party = $party->fresh();

    expect($party->playback_source)->toBe(PlaybackSource::Encore)
        ->and($party->hasFreshPushedPlayback())->toBeTrue();
    $health = app(PartyPlayerControl::class)->control($party, true)['health'];
    expect($health['player']['label'])->toBe('Encore')
        ->and($health['polling'])->toBe('backup');
});

function pausedEncoreFrame(?string $deviceId): PlaybackState
{
    return new PlaybackState(false, 'A', null, 200000, 1000, CarbonImmutable::now(), false, 'off', $deviceId, null, PlaybackSource::Encore);
}

it('drops a paused Encore frame from a device other than the one Polling last saw', function () {
    $party = inactiveEncoreParty(['playback_source' => PlaybackSource::Polling, 'playback_received_at' => now()->subSeconds(5), 'recent_device_id' => 'phone']);
    app(FakeMusicProvider::class)->withTrack(new Track('fake', 'A', 'Name A', 200000, false, true, new AlbumRef('al', 'Album', null), [new ArtistRef('ar', 'Artist')]));

    app(PlaybackSync::class)->apply($party, pausedEncoreFrame('encore-device'));
    expect($party->fresh()->playback_source)->toBe(PlaybackSource::Polling);

    app(PlaybackSync::class)->apply($party->fresh(), pausedEncoreFrame('phone'));
    expect($party->fresh()->playback_source)->toBe(PlaybackSource::Encore);
});
