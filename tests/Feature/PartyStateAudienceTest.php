<?php

use App\Events\Party\UpdatedEvent;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyMemberRole;
use App\Models\User;
use Database\Seeders\PartyMemberRoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(PartyMemberRoleSeeder::class);
    $this->owner = User::factory()->create();
    $this->party = Party::withoutEvents(fn () => Party::forceCreate([
        'code' => 'AUDNCE',
        'name' => 'Audience Party',
        'user_id' => $this->owner->id,
        'backup_playlist_id' => 'secret-playlist',
    ]));
    $this->member = User::factory()->create();
    $this->moderator = User::factory()->create();
    PartyMember::factory()->for($this->party)->for($this->moderator)
        ->create(['role_id' => PartyMemberRole::whereCode('moderator')->firstOrFail()->id]);
    PartyMember::factory()->for($this->party)->for($this->member)
        ->create(['role_id' => PartyMemberRole::whereCode('user')->firstOrFail()->id]);
});

it('gives non-owners only the public state on every page that carries it', function (string $route, string $viewer) {
    $this->actingAs($this->{$viewer})
        ->get(route($route, $this->party->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('playerState.code')
            ->missing('playerState.backup_playlist_id')
            ->where('playerState.status.device', null));
})->with([
    'member show' => ['parties.show', 'member'],
    'moderator songs' => ['parties.songs.index', 'moderator'],
    'moderator moderation' => ['parties.moderation.index', 'moderator'],
]);

it('gives a manager the full state', function () {
    $this->actingAs($this->owner)
        ->get(route('parties.show', $this->party->code))
        ->assertInertia(fn (Assert $page) => $page->where('playerState.backup_playlist_id', 'secret-playlist'));
});

it('broadcasts only the public state', function () {
    $payload = (new UpdatedEvent($this->party))->broadcastWith();

    expect($payload)->not->toHaveKey('backup_playlist_id')
        ->and($payload['status']->device)->toBeNull();
});
