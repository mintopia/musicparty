<?php

use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->party = Party::factory()->create();
    $this->user = User::factory()->create();
    PartyMember::factory()->for($this->party)->for($this->user)->create();
    Sanctum::actingAs($this->user);
});

it('throttles voting per user', function () {
    $song = UpcomingSong::factory()->for($this->party)->create();
    $url = route('api.v1.parties.upcomingsongs.vote.store', [$this->party, $song]);

    for ($i = 0; $i < 60; $i++) {
        $this->postJson($url, ['vote' => 1])->assertSuccessful();
    }

    $this->postJson($url, ['vote' => 1])->assertStatus(429);
});

it('throttles requesting songs per user', function () {
    $url = route('api.v1.parties.upcomingsongs.store', $this->party);

    for ($i = 0; $i < 20; $i++) {
        $this->postJson($url, [])->assertUnprocessable();
    }

    $this->postJson($url, [])->assertStatus(429);
});

it('does not throttle reading the queue with the request limit', function () {
    $url = route('api.v1.parties.upcomingsongs.index', $this->party);

    for ($i = 0; $i < 25; $i++) {
        $this->getJson($url)->assertOk();
    }
});
