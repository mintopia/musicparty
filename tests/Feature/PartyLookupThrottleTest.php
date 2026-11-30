<?php

use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\PlaybackStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('throttles every party-code lookup route per address', function (string $method, Closure $url) {
    for ($i = 0; $i < 60; $i++) {
        expect($this->call($method, $url(Party::factory()->create()->code))->getStatusCode())->not->toBe(429);
    }

    $this->call($method, $url(Party::factory()->create()->code))->assertStatus(429);
})->with([
    'api show' => ['GET', fn (string $code) => route('api.v1.parties.show', $code)],
    'tv page' => ['GET', fn (string $code) => route('parties.tv', $code)],
    'soloist webhook' => ['POST', fn (string $code) => route('webhooks.parties.soloist', $code)],
    'guest redirect' => ['GET', fn (string $code) => route('parties.show', $code)],
    'join' => ['POST', fn (string $code) => route('parties.join')],
]);

it('omits requester id, device name and backup playlist from the anonymous state', function () {
    $party = Party::factory()->create(['backup_playlist_id' => 'pl1']);
    UpcomingSong::factory()->for($party)->for(User::factory())->sentToPlayer()->create();
    app(PlaybackStatus::class)->remember($party, new PlaybackState(true, 'T1', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev1', 'Kitchen Speaker', PlaybackSource::Polling));

    $this->getJson(route('api.v1.parties.show', $party->code))
        ->assertOk()
        ->assertJsonMissingPath('data.status.backup_playlist_id')
        ->assertJsonPath('data.status.status.device', null)
        ->assertJsonPath('data.status.next.user', fn ($nickname) => $nickname !== null)
        ->assertJsonMissingPath('data.status.next.user_id');

    $this->get(route('parties.tv', $party->code))
        ->assertInertia(fn (Assert $page) => $page->missing('state.backup_playlist_id')->missing('state.next.user_id')->etc());
});

it('keeps the full state for authenticated callers', function () {
    $party = Party::factory()->create(['backup_playlist_id' => 'pl1']);
    $requester = User::factory()->create();
    UpcomingSong::factory()->for($party)->for($requester)->sentToPlayer()->create();
    app(PlaybackStatus::class)->remember($party, new PlaybackState(true, 'T1', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev1', 'Kitchen Speaker', PlaybackSource::Polling));
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.parties.show', $party->code))
        ->assertOk()
        ->assertJsonPath('data.status.backup_playlist_id', 'pl1')
        ->assertJsonPath('data.status.status.device.name', 'Kitchen Speaker')
        ->assertJsonPath('data.status.next.user_id', $requester->id);
});
