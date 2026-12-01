<?php

use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PlayedSong;
use App\Models\Song;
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

it('carries the Request id of the playing track but not the requester id in the public state', function () {
    $party = Party::factory()->create();
    $song = Song::factory()->create();
    $request = UpcomingSong::factory()->for($party)->for($song)->for(User::factory())->sentToPlayer()->create();
    PlayedSong::factory()->for($party)->for($song)->create(['upcoming_song_id' => $request->id]);

    $this->getJson(route('api.v1.parties.show', $party->code))
        ->assertOk()
        ->assertJsonPath('data.status.current.upcoming_song_id', $request->id)
        ->assertJsonMissingPath('data.status.current.user_id');
});

it('keeps the full state for callers who can manage the party', function () {
    $party = Party::factory()->create(['backup_playlist_id' => 'pl1']);
    $requester = User::factory()->create();
    UpcomingSong::factory()->for($party)->for($requester)->sentToPlayer()->create();
    app(PlaybackStatus::class)->remember($party, new PlaybackState(true, 'T1', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev1', 'Kitchen Speaker', PlaybackSource::Polling));
    Sanctum::actingAs($party->user);

    $this->getJson(route('api.v1.parties.show', $party->code))
        ->assertOk()
        ->assertJsonPath('data.status.backup_playlist_id', 'pl1')
        ->assertJsonPath('data.status.status.device.name', 'Kitchen Speaker')
        ->assertJsonPath('data.status.next.user_id', $requester->id);
});

it('trims the state for a member who cannot manage the party and keeps it for the owner on the TV page', function () {
    $party = Party::factory()->create(['backup_playlist_id' => 'pl1']);
    $member = User::factory()->create();
    PartyMember::factory()->for($party)->for($member)->create();
    app(PlaybackStatus::class)->remember($party, new PlaybackState(true, 'T1', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev1', 'Kitchen Speaker', PlaybackSource::Polling));

    $this->actingAs($member)->get(route('parties.tv', $party->code))
        ->assertInertia(fn (Assert $page) => $page->missing('state.backup_playlist_id')->where('state.status.device', null)->etc());

    $this->actingAs($party->user)->get(route('parties.tv', $party->code))
        ->assertInertia(fn (Assert $page) => $page->where('state.backup_playlist_id', 'pl1')->where('state.status.device.name', 'Kitchen Speaker')->etc());

    Sanctum::actingAs($member);
    $this->getJson(route('api.v1.parties.show', $party->code))
        ->assertJsonMissingPath('data.status.backup_playlist_id')
        ->assertJsonPath('data.status.status.device', null);
});

it('builds the public state from an allow-list', function () {
    $party = Party::factory()->create();

    expect(array_keys((array) $party->getPublicState()))->toBe(['code', 'name', 'status', 'now', 'current', 'next', 'show_qrcode', 'created_at', 'updated_at']);
});
