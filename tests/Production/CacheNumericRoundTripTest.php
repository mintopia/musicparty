<?php

use App\Models\Party;
use App\Models\User;
use App\Services\Dashboard\SystemHealth;
use App\Services\Playback\WebPlayerGrants;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use App\Services\Spotify\BackoffRequest;
use Illuminate\Support\Facades\Cache;

it('reads back a web player grant through the production cache store', function () {
    $user = User::factory()->create();
    $grants = app(WebPlayerGrants::class);

    $grants->record('1.2', 'private-webplayer.ABC', $user);

    expect($grants->userIdFor('1.2', 'private-webplayer.ABC'))->toBe($user->id);
});

it('reads back the last synced time through the production cache store', function () {
    $party = Party::factory()->create();
    $status = app(PlaybackStatus::class);

    $status->markSynced($party);

    expect($status->lastSyncedAt($party))->not->toBeNull();
});

it('reads back the scheduler heartbeat through the production cache store', function () {
    Cache::put(SystemHealth::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp());

    $scheduler = collect(app(SystemHealth::class)->checks())->firstWhere('key', 'scheduler');

    expect($scheduler['status'])->toBe('ok');
});

it('reads back a Spotify backoff through the production cache store', function () {
    Cache::put('spotify:backoff:control', time() + 60, 60);

    expect(BackoffRequest::backoffRemaining('control'))->toBeGreaterThan(0);
});

it('drops a pushed frame received before the last applied one through the production cache store', function () {
    $party = Party::factory()->create();
    Cache::put("party-pushed-received:{$party->id}", 2000, 60);
    $resolved = false;

    app(PlaybackSync::class)->apply($party, function () use (&$resolved) {
        $resolved = true;

        return null;
    }, 1000);

    expect($resolved)->toBeFalse();
});
