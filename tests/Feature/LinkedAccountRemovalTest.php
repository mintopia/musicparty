<?php

use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\SocialProvider;
use App\Models\User;

function userWithTwoAccounts(): array
{
    $user = User::factory()->create();
    $accounts = LinkedAccount::factory()->count(2)->create(['user_id' => $user->id]);

    return [$user, $accounts[0]];
}

it('shows a confirmation to the owner of the linked account', function () {
    $this->withoutVite();
    [$user, $account] = userWithTwoAccounts();

    $this->actingAs($user)
        ->get(route('linkedaccounts.delete', $account))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Users/LinkedAccountDelete', false)->where('account.id', $account->id));
});

it('removes the linked account for its owner', function () {
    [$user, $account] = userWithTwoAccounts();

    $this->actingAs($user)
        ->delete(route('linkedaccounts.destroy', $account))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('successMessage');

    expect(LinkedAccount::find($account->id))->toBeNull();
});

it('refuses to remove the only linked account', function () {
    $user = User::factory()->create();
    $account = LinkedAccount::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->delete(route('linkedaccounts.destroy', $account))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('errorMessage');

    expect(LinkedAccount::find($account->id))->not->toBeNull();
});

it('does not show the confirmation for the only linked account', function () {
    $user = User::factory()->create();
    $account = LinkedAccount::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('linkedaccounts.delete', $account))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('errorMessage');
});

it('stops another user viewing the confirmation or removing the account', function () {
    [, $account] = userWithTwoAccounts();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('linkedaccounts.delete', $account))->assertForbidden();
    $this->actingAs($stranger)->delete(route('linkedaccounts.destroy', $account))->assertForbidden();

    expect(LinkedAccount::find($account->id))->not->toBeNull();
});

it('keeps the link flow on the return route', function () {
    expect(route('linkedaccounts.store', 'discord', false))->toBe('/profile/accounts/discord/return')
        ->and(route('linkedaccounts.delete', 5, false))->toBe('/profile/accounts/5/delete');
});

it('lists the hosted parties and remaining logins when unlinking Spotify Playback', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $discord = SocialProvider::factory()->create(['code' => 'discord', 'name' => 'Discord', 'auth_enabled' => true]);
    $spotify = SocialProvider::factory()->create(['code' => 'spotify', 'name' => 'Spotify', 'auth_enabled' => false]);
    LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $discord->id]);
    $account = LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $spotify->id, 'name' => 'Jessica Smith']);
    Party::factory()->create(['user_id' => $user->id, 'name' => 'Lounge Mix', 'provider_id' => 'spotify']);
    Party::factory()->create(['user_id' => $user->id, 'name' => 'Another Owner', 'provider_id' => 'fake']);
    Party::factory()->create(['name' => 'Someone Elses', 'provider_id' => 'spotify']);

    $this->actingAs($user)
        ->get(route('linkedaccounts.delete', $account))
        ->assertInertia(fn ($page) => $page
            ->where('account.providerCode', 'spotify')
            ->where('account.name', 'Jessica Smith')
            ->where('account.usedForLogin', false)
            ->where('otherLogins', ['Discord'])
            ->has('parties', 1)
            ->where('parties.0.name', 'Lounge Mix'));
});

it('says a login account will stop working for login and lists no parties for it', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $discord = SocialProvider::factory()->create(['code' => 'discord', 'name' => 'Discord', 'auth_enabled' => true]);
    $steam = SocialProvider::factory()->create(['code' => 'steam', 'name' => 'Steam', 'auth_enabled' => true]);
    $account = LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $discord->id]);
    LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $steam->id]);
    Party::factory()->create(['user_id' => $user->id, 'provider_id' => 'spotify']);

    $this->actingAs($user)
        ->get(route('linkedaccounts.delete', $account))
        ->assertInertia(fn ($page) => $page
            ->where('account.usedForLogin', true)
            ->where('otherLogins', ['Steam'])
            ->has('parties', 0));
});
