<?php

use App\Models\Party;
use App\Models\PartyMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->withSpotify()->create();
    $this->admin->forceFill(['first_login' => false])->save();
    $this->admin->roles()->attach(Role::query()->forceCreate(['code' => 'admin', 'name' => 'Admin']));
    $this->party = Party::factory()->create(['user_id' => $this->admin->id]);
    $this->payload = ['name' => $this->party->name, 'backup_playlist_id' => 'other', 'custom_backup_playlist_id' => 'abc'];
});

it('saves and clears the listen URL from party settings', function () {
    $this->actingAs($this->admin)->put(route('parties.update', $this->party->code), $this->payload + ['listen_url' => 'https://stream.lan/party'])
        ->assertSessionHasNoErrors();
    expect($this->party->fresh()->listen_url)->toBe('https://stream.lan/party');

    $this->actingAs($this->admin)->put(route('parties.update', $this->party->code), $this->payload + ['listen_url' => ''])
        ->assertSessionHasNoErrors();
    expect($this->party->fresh()->listen_url)->toBeNull();
});

it('rejects listen URLs that are not http(s) links or are too long', function (string $url) {
    $this->party->forceFill(['listen_url' => 'https://stream.lan/party'])->save();

    $this->actingAs($this->admin)->put(route('parties.update', $this->party->code), $this->payload + ['listen_url' => $url])
        ->assertSessionHasErrors('listen_url');
    expect($this->party->fresh()->listen_url)->toBe('https://stream.lan/party');
})->with([
    'script scheme' => 'javascript:alert(1)',
    'not a URL' => 'stream dot lan',
    'other scheme' => 'ftp://stream.lan/party',
    'over 2048 characters' => 'https://stream.lan/'.str_repeat('a', 2030),
]);

it('accepts a listen URL of 2048 characters', function () {
    $url = 'https://stream.lan/'.str_repeat('a', 2029);

    $this->actingAs($this->admin)->put(route('parties.update', $this->party->code), $this->payload + ['listen_url' => $url])
        ->assertSessionHasNoErrors();
    expect($this->party->fresh()->listen_url)->toBe($url);
});

it('sends the listen URL to the party settings form', function () {
    $this->party->forceFill(['listen_url' => 'https://stream.lan/party'])->save();

    $this->actingAs($this->admin)->get(route('parties.edit', $this->party->code))
        ->assertInertia(fn ($page) => $page->where('party.listen_url', 'https://stream.lan/party'));
});

it('shares each membership listen URL with the layout', function () {
    $member = User::factory()->create();
    PartyMember::factory()->create(['party_id' => $this->party->id, 'user_id' => $member->id]);
    $quiet = Party::factory()->create();
    PartyMember::factory()->create(['party_id' => $quiet->id, 'user_id' => $member->id]);
    $this->party->forceFill(['listen_url' => 'https://stream.lan/party'])->save();

    $this->actingAs($member)->get(route('parties.show', $this->party->code))
        ->assertInertia(fn ($page) => $page
            ->where('auth.parties', fn ($parties) => collect($parties)->pluck('listenUrl', 'code')->all() === [
                $this->party->code => 'https://stream.lan/party',
                $quiet->code => null,
            ]));
});
