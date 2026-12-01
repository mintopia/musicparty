<?php

use App\Enums\StartTargetKind;
use App\Models\Party;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Playback\StartPlayback;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeSpotify;

function pausedOnA(): array
{
    FakeSpotify::install();
    $party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'poll' => true, 'backup_playlist_id' => 'BACKUP']);
    Cache::flush();
    $fake = app(FakeMusicProvider::class)->withTrack(new Track('fake', 'A', 'Name A', 200000, false, true, new AlbumRef('album-A', 'Album', null), [new ArtistRef('artist1XXXXXXXXXXXXXXX', 'Artist')]));
    $paused = new PlaybackState(false, 'A', null, 200000, 72000, CarbonImmutable::now(), false, 'off', 'dev-1', 'Device', PlaybackSource::WebPlayer);
    app(PlaybackSync::class)->apply($party, $paused);

    return [$party->fresh(), $fake];
}

it('keeps the paused track and position when a later poll finds Spotify has dropped the session', function () {
    [$party] = pausedOnA();
    $this->travel(3)->minutes();

    app(PlaybackSync::class)->apply($party->fresh(), PlaybackState::idle(PlaybackSource::Polling));

    $recalled = app(PlaybackStatus::class)->recall($party);
    expect($party->fresh()->song->provider_track_id)->toBe('A')
        ->and($recalled->trackId)->toBe('A')
        ->and($recalled->isPlaying)->toBeFalse()
        ->and($recalled->progressMs)->toBe(72000);
});

it('still clears the current track when playback that was running goes idle', function () {
    [$party] = pausedOnA();
    app(PlaybackSync::class)->apply($party->fresh(), new PlaybackState(true, 'A', null, 200000, 80000, CarbonImmutable::now()->addSecond(), false, 'off', 'dev-1', 'Device', PlaybackSource::WebPlayer));
    $this->travel(3)->minutes();

    app(PlaybackSync::class)->apply($party->fresh(), PlaybackState::idle(PlaybackSource::Polling));

    expect($party->fresh()->song_id)->toBeNull();
});

it('resumes the paused track at its position when Spotify has nothing loaded', function () {
    [$party, $fake] = pausedOnA();
    $this->travel(3)->minutes();
    app(PlaybackSync::class)->apply($party->fresh(), PlaybackState::idle(PlaybackSource::Polling));
    $fake->withPlayback(null);
    Sanctum::actingAs($party->user);

    $this->postJson(route('api.v1.parties.control', $party), ['action' => 'play', 'deviceId' => 'dev-2'])->assertOk();

    $calls = $fake->callsTo('play');
    expect($calls)->toHaveCount(1)
        ->and($calls[0][0])->toBe('dev-2')
        ->and($calls[0][1]->id)->toBe('A')
        ->and($calls[0][2])->toBe(72000)
        ->and($fake->callsTo('playInContext'))->toBeEmpty();
});

it('offers to resume the paused track rather than the next request after the session drops', function () {
    [$party] = pausedOnA();
    $this->travel(3)->minutes();
    app(PlaybackSync::class)->apply($party->fresh(), PlaybackState::idle(PlaybackSource::Polling));

    $target = app(StartPlayback::class)->target($party->fresh(), null);

    expect($target->kind)->toBe(StartTargetKind::Resume)
        ->and($target->track->id)->toBe('A')
        ->and($target->positionMs)->toBe(72000);
});

it('resumes by URI at position zero when the paused track is at 0:00', function () {
    [$party, $fake] = pausedOnA();
    $fake->withPlayback(new PlaybackState(false, 'A', null, 200000, 0, CarbonImmutable::now(), false, 'off', 'dev-1', 'Device', PlaybackSource::Polling));
    Sanctum::actingAs($party->user);

    $this->postJson(route('api.v1.parties.control', $party), ['action' => 'play'])->assertOk();

    $calls = $fake->callsTo('play');
    expect($calls)->toHaveCount(1)
        ->and($calls[0][1]->id)->toBe('A')
        ->and($calls[0][2])->toBe(0);
});

it('does not restart a deliberately paused party when forcing playback after the session drops', function () {
    [$party, $fake] = pausedOnA();
    $party->forceFill(['force' => true, 'device_id' => 'dev-1'])->saveQuietly();
    $fake->withPlayback(null);

    app(PlaybackSync::class)->sync($party->fresh());

    expect($fake->callsTo('playInContext'))->toBeEmpty()
        ->and($fake->callsTo('play'))->toBeEmpty();
});
