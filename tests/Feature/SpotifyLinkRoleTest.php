<?php

use App\Models\LinkedAccount;
use App\Models\Role;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\SocialProviders\DiscordProvider;
use App\Services\SocialProviders\SpotifyProvider;
use App\Services\SocialProviders\SpotifySearchProvider;
use Database\Seeders\RolesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

const SPOTIFY_DENIED = 'You need permission to create parties before you can link Spotify.';

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    User::factory()->create();
});

function enabledProvider(string $class, string $code, array $state): SocialProvider
{
    $provider = providerFor($class, $code);
    $provider->forceFill($state)->save();

    return $provider;
}

function spotifyLinkUser(?string $role): User
{
    $user = User::factory()->create(['first_login' => false]);
    if ($role !== null) {
        $user->roles()->attach(Role::whereCode($role)->firstOrFail());
    }

    return $user;
}

it('refuses to start a Spotify link without the create-party or admin role', function (string $code, string $class) {
    enabledProvider($class, $code, ['enabled' => true]);

    $this->actingAs(spotifyLinkUser(null))
        ->get(route('linkedaccounts.create', $code))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('errorMessage', SPOTIFY_DENIED);
})->with([
    'playback' => ['spotify', SpotifyProvider::class],
    'search' => ['spotifysearch', SpotifySearchProvider::class],
]);

it('refuses to complete a Spotify link without the role', function (string $code, string $class) {
    enabledProvider($class, $code, ['enabled' => true]);
    fakeRemoteUser('s1', 's@example.com');
    $user = spotifyLinkUser(null);

    $this->actingAs($user)
        ->get(route('linkedaccounts.store', $code))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('errorMessage', SPOTIFY_DENIED);

    expect($user->accounts()->count())->toBe(0);
})->with([
    'playback' => ['spotify', SpotifyProvider::class],
    'search' => ['spotifysearch', SpotifySearchProvider::class],
]);

it('lets create-party and admin users link Spotify', function (string $role) {
    enabledProvider(SpotifyProvider::class, 'spotify', ['enabled' => true]);
    fakeRemoteUser('s1', 's@example.com');
    $user = spotifyLinkUser($role);

    $this->actingAs($user)
        ->get(route('linkedaccounts.store', 'spotify'))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('successMessage');

    expect($user->accounts()->sole()->external_id)->toBe('s1');
})->with(['create-party', 'admin']);

it('still lets a user without the role link other providers', function () {
    enabledProvider(DiscordProvider::class, 'discord', ['enabled' => true]);
    fakeRemoteUser('d1', 'd@example.com');
    $user = spotifyLinkUser(null);

    $this->actingAs($user)->get(route('linkedaccounts.store', 'discord'))->assertSessionHas('successMessage');

    expect($user->accounts()->count())->toBe(1);
});

it('does not create a user or link when a new signup uses Spotify without a role', function () {
    enabledProvider(SpotifyProvider::class, 'spotify', ['enabled' => true, 'auth_enabled' => true]);
    fakeRemoteUser('s1', 's@example.com');

    $this->get(route('login.return', 'spotify'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', SPOTIFY_DENIED);

    expect(User::count())->toBe(1)->and(LinkedAccount::count())->toBe(0);
    $this->assertGuest();
});

it('logs in through Spotify only when the existing user still has the role', function (?string $role, bool $allowed) {
    $provider = enabledProvider(SpotifyProvider::class, 'spotify', ['enabled' => true, 'auth_enabled' => true]);
    $user = spotifyLinkUser($role);
    LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $provider->id, 'external_id' => 's1']);
    fakeRemoteUser('s1', 's@example.com');

    $response = $this->get(route('login.return', 'spotify'));

    if ($allowed) {
        $this->assertAuthenticatedAs($user);
    } else {
        $response->assertRedirect(route('login'))->assertSessionHas('errorMessage', SPOTIFY_DENIED);
        $this->assertGuest();
    }
})->with([
    'create-party' => ['create-party', true],
    'admin' => ['admin', true],
    'no role' => [null, false],
]);

it('lets a user without the role unlink an existing Spotify account', function () {
    $provider = providerFor(SpotifyProvider::class, 'spotify');
    $user = spotifyLinkUser(null);
    $spotify = LinkedAccount::factory()->create(['user_id' => $user->id, 'social_provider_id' => $provider->id]);
    LinkedAccount::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->delete(route('linkedaccounts.destroy', $spotify))
        ->assertSessionHas('successMessage');

    expect(LinkedAccount::find($spotify->id))->toBeNull();
});

it('redirects the Spotify page away for users without the role', function () {
    $this->actingAs(spotifyLinkUser(null))
        ->get(route('user.spotify'))
        ->assertRedirect(route('user.profile'))
        ->assertSessionHas('errorMessage', SPOTIFY_DENIED);
});

it('shares the ability and hides Spotify from the profile link list', function (?string $role, bool $can) {
    $this->withoutVite();
    enabledProvider(SpotifyProvider::class, 'spotify', ['enabled' => true]);
    enabledProvider(SpotifySearchProvider::class, 'spotifysearch', ['enabled' => true]);
    enabledProvider(DiscordProvider::class, 'discord', ['enabled' => true]);

    $this->actingAs(spotifyLinkUser($role))
        ->get(route('user.profile'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.linkSpotify', $can)
            ->where('availableLinks', fn ($links) => collect($links)->pluck('code')->sort()->values()->all()
                === ($can ? ['discord', 'spotify', 'spotifysearch'] : ['discord'])));
})->with([
    'no role' => [null, false],
    'create-party' => ['create-party', true],
    'admin' => ['admin', true],
]);
