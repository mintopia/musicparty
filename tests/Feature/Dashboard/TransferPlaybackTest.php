<?php

use App\Services\Music\Data\Device;
use App\Services\Music\Data\PlaybackSource;
use App\Services\PlaybackStatus;
use App\Services\Spotify\SpotifyBackoffException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->fake = dashboardFake()->withDevices([
        new Device('web', 'Music Party NPRN', 'Computer', true),
        new Device('speaker', 'Soloist', 'Speaker', false),
        new Device('tv', 'Living Room TV', 'TV', false, true),
    ]);
    $this->party = dashboardParty();
    Sanctum::actingAs($this->party->user);
});

function transferPlayback(mixed $test, ?string $deviceId = 'speaker'): TestResponse
{
    return $test->postJson(route('api.v1.parties.playback.transfer', $test->party), ['deviceId' => $deviceId]);
}

it('moves playback through the Web API without sending a play command', function (bool $playing) {
    app(PlaybackStatus::class)->remember($this->party, dashboardPlaying('cur', playing: $playing));

    transferPlayback($this)->assertNoContent();

    expect($this->fake->callsTo('transferPlayback'))->toBe([['speaker']])
        ->and($this->fake->callsTo('play'))->toBeEmpty()
        ->and($this->fake->callsTo('playInContext'))->toBeEmpty()
        ->and($this->party->fresh()->recent_device_id)->toBe('speaker');
    $remembered = app(PlaybackStatus::class)->recall($this->party);
    expect($remembered->deviceId)->toBe('speaker')
        ->and($remembered->deviceName)->toBe('Soloist')
        ->and($remembered->isPlaying)->toBe($playing);
})->with(['paused' => false, 'playing' => true]);

it('moves the party off a pushed Player when playback goes to another device', function (PlaybackSource $source) {
    $this->party->forceFill(['playback_source' => $source, 'playback_received_at' => now(), 'device_id' => 'web', 'recent_device_id' => 'web'])->saveQuietly();
    app(PlaybackStatus::class)->remember($this->party, dashboardPlaying('cur', playing: false)->withSource($source)->withDevice('web', 'Music Party NPRN'));

    transferPlayback($this)->assertNoContent();

    $party = $this->party->fresh();
    expect($party->playback_source)->toBe(PlaybackSource::Polling)
        ->and($party->hasFreshPushedPlayback())->toBeFalse()
        ->and(app(PlaybackStatus::class)->recall($party)->source)->toBe(PlaybackSource::Polling);
})->with([PlaybackSource::WebPlayer, PlaybackSource::Encore]);

it('keeps a pushed Player as the source when playback goes to its own device', function () {
    $this->party->forceFill(['playback_source' => PlaybackSource::WebPlayer, 'playback_received_at' => now(), 'device_id' => 'web'])->saveQuietly();

    transferPlayback($this, 'web')->assertNoContent();

    expect($this->party->fresh()->playback_source)->toBe(PlaybackSource::WebPlayer);
});

it('answers 422 device_not_found for a device Spotify no longer lists', function () {
    transferPlayback($this, 'gone')->assertStatus(422)->assertJsonPath('code', 'device_not_found');

    expect($this->fake->callsTo('transferPlayback'))->toBeEmpty();
});

it('answers 409 device_restricted for a device that cannot be controlled remotely', function () {
    transferPlayback($this, 'tv')->assertStatus(409)->assertJsonPath('code', 'device_restricted');
});

it('requires a device id', function () {
    transferPlayback($this, null)->assertUnprocessable();
});

it('answers 409 when the Spotify link must be renewed', function () {
    $this->fake->withRelinkRequired();

    transferPlayback($this)->assertStatus(409)->assertJsonPath('code', 'relink_required');
});

it('answers 503 with Retry-After when Spotify is rate limiting', function () {
    $this->fake->withPlaybackFailure(new SpotifyBackoffException(9));

    transferPlayback($this)->assertStatus(503)->assertHeader('Retry-After', '9')->assertJson(['code' => 'rate_limited']);
});

it('answers 409 busy while another sync holds the lock', function () {
    config(['musicparty.prevent_overlapping_updates' => true]);
    $lock = Cache::lock("party-sync:{$this->party->id}", 30);
    $lock->get();

    transferPlayback($this)->assertStatus(409)->assertJsonPath('code', 'busy');

    expect($this->fake->callsTo('transferPlayback'))->toBeEmpty();
    $lock->release();
});

it('keeps non-managers out', function () {
    Sanctum::actingAs(dashboardUser($this->party, 'vip'));

    transferPlayback($this)->assertForbidden();

    expect($this->fake->callsTo('transferPlayback'))->toBeEmpty();
});
