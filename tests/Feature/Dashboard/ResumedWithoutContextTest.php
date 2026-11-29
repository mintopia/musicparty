<?php

use App\Models\Song;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Playback\PartyDashboardCache;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use App\Services\Spotify\SpotifyBackoffException;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->fake = dashboardFake();
    $this->party = dashboardParty();
    $this->party->forceFill(['context_playlist_id' => 'ctx1'])->saveQuietly();
    $current = Song::factory()->create(['provider_id' => 'spotify', 'provider_track_id' => 'cur']);
    $this->party->song()->associate($current)->saveQuietly();
    $this->fake->withTrack(dashboardTrack('cur'));
});

function resumedControl(mixed $test): array
{
    PartyDashboardCache::forget($test->party);
    $props = null;
    $test->actingAs($test->party->user)->get(route('parties.dashboard', $test->party->code))->assertOk()
        ->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

    return $props['control'];
}

function pressPlay(mixed $test): void
{
    $test->actingAs($test->party->user)->postJson(route('api.v1.parties.control', $test->party), ['action' => 'play'])->assertOk();
}

it('treats contextless playback as party playback for as long as it plays', function () {
    $this->fake->withPlayback(dashboardPlaying('cur', progressMs: 73000));
    $this->travel(7)->hours();

    $control = resumedControl($this);
    expect($control['playingFrom']['kind'])->toBe('party')
        ->and($control['start']['state'])->toBe('hidden');
});

it('does not treat contextless paused playback as playing from the party', function () {
    $this->fake->withPlayback(dashboardPlaying('cur', playing: false, progressMs: 73000));

    expect(resumedControl($this)['playingFrom']['kind'])->toBe('nothing');
});

it('still reports a foreign context as outside', function () {
    $this->fake->withPlayback(dashboardPlaying('cur', contextUri: 'spotify:user:abc:collection'))->withContextName('spotify:user:abc:collection', 'Liked Songs');

    expect(resumedControl($this)['playingFrom']['kind'])->toBe('outside');
});

it('hides the Start panel when a pushed Player is playing and the provider state is unavailable', function () {
    $this->party->forceFill(['playback_source' => PlaybackSource::WebPlayer, 'playback_received_at' => now()])->saveQuietly();
    $pushed = new PlaybackState(true, 'cur', null, 180000, 5000, CarbonImmutable::now(), false, 'off', 'web-1', 'Music Party', PlaybackSource::WebPlayer);
    app(PlaybackStatus::class)->remember($this->party, $pushed);
    $this->fake->withPlaybackFailure(new SpotifyBackoffException(12));

    $control = resumedControl($this);
    expect($control['playingFrom']['kind'])->toBe('party')
        ->and($control['start']['state'])->toBe('hidden');
});

it('resumes at the new position on a second pause and resume cycle', function () {
    $this->fake->withPlayback(dashboardPlaying('cur', playing: false, progressMs: 72000));
    pressPlay($this);
    $paused = new PlaybackState(false, 'cur', null, 180000, 120000, CarbonImmutable::now()->addSeconds(5), false, 'off', 'fake-device', 'Fake Speaker', PlaybackSource::Polling);
    app(PlaybackSync::class)->apply($this->party->fresh(), $paused);
    $this->fake->withPlayback($paused);

    pressPlay($this);

    $calls = $this->fake->callsTo('play');
    expect($calls)->toHaveCount(2)
        ->and($calls[0][2])->toBe(72000)
        ->and($calls[1][1]->id)->toBe('cur')
        ->and($calls[1][2])->toBe(120000)
        ->and($this->fake->callsTo('playInContext'))->toBeEmpty();
});
