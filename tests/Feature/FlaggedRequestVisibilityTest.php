<?php

use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyMemberRole;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function flaggedVisibilityMember(Party $party, string $roleCode, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $member = new PartyMember;
    $member->party()->associate($party);
    $member->user()->associate($user);
    $member->role()->associate(PartyMemberRole::query()->where('code', $roleCode)->first() ?? PartyMemberRole::query()->forceCreate(['code' => $roleCode, 'name' => ucfirst($roleCode)]));
    $member->save();

    return $user;
}

beforeEach(function () {
    $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true]);
    $this->requester = User::factory()->create();
    $this->request = UpcomingSong::factory()->for($this->party)->create([
        'song_id' => Song::factory()->create()->id,
        'user_id' => $this->requester->id,
        'queued_at' => null,
        'flagged_at' => now(),
    ]);
});

function flaggedVisibilityCall(string $endpoint, Party $party, UpcomingSong $request)
{
    return $endpoint === 'show'
        ? test()->getJson(route('api.v1.parties.upcomingsongs.show', [$party, $request]))
        : test()->postJson(route('api.v1.parties.upcomingsongs.vote.store', [$party, $request]), ['vote' => 0]);
}

it('hides a flagged request from other members', function (string $endpoint) {
    Sanctum::actingAs(flaggedVisibilityMember($this->party, 'user'));

    flaggedVisibilityCall($endpoint, $this->party, $this->request)->assertForbidden();
})->with(['show', 'vote']);

it('shows a flagged request to a moderator and the requester', function (string $role) {
    $user = $role === 'requester'
        ? flaggedVisibilityMember($this->party, 'user', $this->requester)
        : flaggedVisibilityMember($this->party, $role);
    Sanctum::actingAs($user);

    flaggedVisibilityCall('show', $this->party, $this->request)->assertOk();
    flaggedVisibilityCall('vote', $this->party, $this->request)->assertOk();
})->with(['moderator', 'owner', 'requester']);

it('still shows an unflagged request to any member', function () {
    $this->request->forceFill(['flagged_at' => null])->save();
    Sanctum::actingAs(flaggedVisibilityMember($this->party, 'user'));

    flaggedVisibilityCall('show', $this->party, $this->request)->assertOk();
});
