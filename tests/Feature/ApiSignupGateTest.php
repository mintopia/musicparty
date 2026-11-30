<?php

use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects API use before signup is complete and creates no membership', function () {
    $party = Party::factory()->create();
    $song = UpcomingSong::factory()->for($party)->create();
    Sanctum::actingAs(User::factory()->create(['first_login' => true]));

    $this->getJson(route('api.v1.parties.upcomingsongs.index', $party))->assertForbidden();
    $this->postJson(route('api.v1.parties.upcomingsongs.store', $party), [])->assertForbidden();
    $this->postJson(route('api.v1.parties.upcomingsongs.vote.store', [$party, $song]), ['vote' => 1])->assertForbidden();

    expect(PartyMember::count())->toBe(0);
});

it('lets users who completed signup use the API', function () {
    $party = Party::factory()->create();
    $user = User::factory()->create(['first_login' => false]);
    PartyMember::factory()->for($party)->for($user)->create();
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.parties.upcomingsongs.index', $party))->assertOk();
});

it('answers JSON 403 on every API route regardless of the Accept header', function () {
    $party = Party::factory()->create();
    Sanctum::actingAs(User::factory()->create(['first_login' => true]));
    $headers = ['Accept' => 'text/html'];

    $this->get(route('api.v1.parties.upcomingsongs.index', $party), $headers)->assertForbidden()->assertJsonPath('message', fn ($message) => is_string($message));
    $this->get(route('api.v1.parties.show', $party), $headers)->assertForbidden()->assertJsonStructure(['message']);
});
