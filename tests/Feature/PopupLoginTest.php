<?php

use App\Exceptions\SocialProviderException;
use App\Http\Responses\Login\PopupLoginResponder;
use App\Models\LinkedAccount;
use App\Models\User;
use App\Services\LoginHandoff;
use App\Services\SocialProviders\DiscordProvider;
use App\Services\SocialProviders\SteamProvider;
use App\Services\UserSignIn;
use App\Support\PopupLoginSession;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

const POPUP_NONCE = 'abcdef0123456789abcdef0123456789';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesSeeder::class);
});

function popupStartUrl(string $code = 'discord', ?string $nonce = POPUP_NONCE): string
{
    return route('login.popup.start', ['socialprovider' => $code] + ($nonce === null ? [] : ['nonce' => $nonce]));
}

function popupSessionFor(string $provider = 'discord', string $nonce = POPUP_NONCE): array
{
    return [PopupLoginSession::KEY => PopupLoginSession::start($nonce, $provider)->toSession()];
}

function handoffCodeFor(User $user): string
{
    return app(LoginHandoff::class)->issue($user);
}

it('stores the nonce and redirects to the provider when the popup starts', function () {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'new@example.com');

    $this->get(popupStartUrl())->assertRedirectContains('provider.test');

    expect(session(PopupLoginSession::KEY))->toMatchArray(['nonce' => POPUP_NONCE, 'provider' => 'discord'])
        ->and(session(PopupLoginSession::KEY)['expires_at'])->toBeInt();
    $this->assertGuest();
});

it('starts a steam popup with its own nonce intact', function () {
    providerFor(SteamProvider::class, 'steam');
    fakeRemoteUser('76561198000000001', null);

    $this->get(popupStartUrl('steam'));

    expect(session(PopupLoginSession::KEY)['nonce'])->toBe(POPUP_NONCE)
        ->and(session(SteamProvider::NONCE_SESSION_KEY))->toBeString()->toHaveLength(40);
});

it('completes a steam popup login', function () {
    providerFor(SteamProvider::class, 'steam');
    fakeRemoteUser('76561198000000001', null);

    $this->withSession(popupSessionFor('steam') + [SteamProvider::NONCE_SESSION_KEY => 'steam-nonce'])
        ->get(route('login.return', ['socialprovider' => 'steam', 'nonce' => 'steam-nonce']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/LoginPopupComplete')
            ->where('status', 'success')
            ->where('nonce', POPUP_NONCE));

    $this->assertAuthenticated();
});

it('rejects an invalid popup nonce', function (?string $nonce) {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'new@example.com');

    $this->get(popupStartUrl('discord', $nonce))->assertStatus(400);

    expect(session(PopupLoginSession::KEY))->toBeNull();
})->with([
    'missing' => [null],
    'too short' => ['abc123'],
    'bad characters' => ['abcdef0123456789abcdef01234567!?'],
    'too long' => [str_repeat('a', 129)],
]);

it('renders the error page when the provider is not enabled for login', function (array $flags) {
    providerFor(DiscordProvider::class, 'discord')->forceFill($flags)->save();

    $this->get(popupStartUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/LoginPopupComplete')
            ->where('status', 'error')
            ->where('code', null)
            ->where('nonce', POPUP_NONCE)
            ->where('message', 'Unable to log in')
            ->where('fallbackUrl', route('login')));

    expect(session(PopupLoginSession::KEY))->toBeNull();
})->with([
    'auth disabled' => [['auth_enabled' => false]],
    'provider disabled' => [['enabled' => false]],
]);

it('issues a code without oauth when the popup is already signed in', function () {
    providerFor(DiscordProvider::class, 'discord');
    $user = User::factory()->create();
    $issued = null;

    $this->actingAs($user)->get(popupStartUrl())
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$issued): void {
            $page
                ->component('Users/LoginPopupComplete')
                ->where('status', 'success')
                ->where('nonce', POPUP_NONCE)
                ->where('message', null)
                ->where('fallbackUrl', route('home'))
                ->where('code', function ($code) use (&$issued) {
                    $issued = $code;

                    return is_string($code) && strlen($code) === 64;
                });
        });

    expect(app(LoginHandoff::class)->redeem($issued)?->is($user))->toBeTrue()
        ->and(session(PopupLoginSession::KEY))->toBeNull();
});

it('uses the intended url as the fallback for a signed in popup', function () {
    providerFor(DiscordProvider::class, 'discord');
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['url.intended' => 'https://example.test/parties/ABCD'])
        ->get(popupStartUrl())
        ->assertInertia(fn (Assert $page) => $page
            ->where('fallbackUrl', 'https://example.test/parties/ABCD')
            ->etc());

    expect(session('url.intended'))->toBe('https://example.test/parties/ABCD');
});

it('renders success with a code and signs the popup session in on callback', function () {
    $provider = providerFor(DiscordProvider::class, 'discord');
    $account = LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);
    $issued = null;

    $this->withSession(popupSessionFor())
        ->get(route('login.return', 'discord'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$issued): void {
            $page
                ->component('Users/LoginPopupComplete')
                ->where('status', 'success')
                ->where('nonce', POPUP_NONCE)
                ->where('message', null)
                ->where('fallbackUrl', route('home'))
                ->where('code', function ($code) use (&$issued) {
                    $issued = $code;

                    return is_string($code) && strlen($code) === 64;
                });
        });

    $this->assertAuthenticatedAs($account->user);
    expect($account->user->fresh()->last_login)->not->toBeNull()
        ->and(session(PopupLoginSession::KEY))->toBeNull()
        ->and(app(LoginHandoff::class)->redeem($issued)?->is($account->user))->toBeTrue();
});

it('renders the flashed message when the provider rejects the callback in popup mode', function () {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'a@example.com', failure: new SocialProviderException('Provider said no'));

    $this->withSession(popupSessionFor())
        ->get(route('login.return', 'discord'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/LoginPopupComplete')
            ->where('status', 'error')
            ->where('code', null)
            ->where('nonce', POPUP_NONCE)
            ->where('message', 'Provider said no')
            ->where('fallbackUrl', route('login')));

    $this->assertGuest();
});

it('renders a generic error when the callback throws in popup mode', function () {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'a@example.com', failure: new RuntimeException('boom'));

    $this->withSession(popupSessionFor())
        ->get(route('login.return', 'discord'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'error')
            ->where('message', 'Unable to log in')
            ->etc());

    $this->assertGuest();
});

it('renders the error page when the callback provider is disabled in popup mode', function () {
    providerFor(DiscordProvider::class, 'discord')->forceFill(['enabled' => false])->save();
    fakeRemoteUser('d1', 'a@example.com');

    $this->withSession(popupSessionFor())
        ->get(route('login.return', 'discord'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'error')
            ->where('message', 'Unable to log in')
            ->etc());

    $this->assertGuest();
});

it('renders the error page for a suspended user in popup mode', function () {
    $provider = providerFor(DiscordProvider::class, 'discord');
    $account = LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    $account->user->forceFill(['suspended' => true])->save();
    fakeRemoteUser('d1', null);

    $this->withSession(popupSessionFor())
        ->get(route('login.return', 'discord'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'error')
            ->where('code', null)
            ->where('message', 'Your account has been suspended')
            ->etc());

    $this->assertGuest();
});

it('leaves the normal callback redirect unchanged without a popup nonce', function () {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'new@example.com', ['verified' => true]);

    $this->get(route('login.return', 'discord'))->assertRedirect(route('home'));

    $this->assertAuthenticated();
});

it('logs in and redirects home when a code is redeemed', function () {
    $user = User::factory()->create();

    $this->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)])
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
});

it('redirects a redeemed login to the intended url', function () {
    $user = User::factory()->create();

    $this->withSession(['url.intended' => 'https://example.test/parties/ABCD'])
        ->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)])
        ->assertRedirect('https://example.test/parties/ABCD');

    $this->assertAuthenticatedAs($user);
});

it('keeps the intended url for a first login so signup can use it', function () {
    $user = User::factory()->create(['first_login' => true]);

    $this->withSession(['url.intended' => 'https://example.test/parties/ABCD'])
        ->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)])
        ->assertRedirect('https://example.test/parties/ABCD');

    expect(session('url.intended'))->toBe('https://example.test/parties/ABCD');
});

it('consumes the intended url on redeem for an established user', function () {
    $user = User::factory()->create(['first_login' => false]);

    $this->withSession(['url.intended' => 'https://example.test/parties/ABCD'])
        ->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)]);

    expect(session('url.intended'))->toBeNull();
});

it('honours the intended url when the popup already signed the shared session in', function () {
    $user = User::factory()->create(['first_login' => false]);

    $this->actingAs($user)
        ->withSession(['url.intended' => 'https://example.test/parties/ABCD'])
        ->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)])
        ->assertRedirect('https://example.test/parties/ABCD');
    $this->assertAuthenticatedAs($user);
});

it('accepts a handoff code only once', function () {
    $user = User::factory()->create();
    $code = handoffCodeFor($user);

    $this->post(route('login.popup.redeem'), ['code' => $code])->assertRedirect(route('home'));
    auth()->logout();

    $this->post(route('login.popup.redeem'), ['code' => $code])
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', 'Unable to log in');
    $this->assertGuest();
});

it('rejects an unknown code', function () {
    $this->post(route('login.popup.redeem'), ['code' => str_repeat('a', 64)])
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', 'Unable to log in');

    $this->assertGuest();
});

it('rejects a malformed code', function (string $code) {
    $this->post(route('login.popup.redeem'), ['code' => $code])->assertSessionHasErrors('code');

    $this->assertGuest();
})->with([
    'wrong length' => ['short'],
    'empty' => [''],
]);

it('rejects a code that a concurrent redemption has already claimed', function () {
    $user = User::factory()->create();
    $code = handoffCodeFor($user);
    Cache::add('login-handoff-used:'.hash('sha256', $code), true, 120);

    $this->post(route('login.popup.redeem'), ['code' => $code])
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', 'Unable to log in');

    $this->assertGuest();
});

it('updates last login and regenerates the session on redeem', function () {
    $user = User::factory()->create(['last_login' => null]);
    $this->withSession(['x' => 1]);
    $sessionId = $this->app['session.store']->getId();

    $this->post(route('login.popup.redeem'), ['code' => handoffCodeFor($user)]);

    expect($user->fresh()->last_login)->not->toBeNull()
        ->and($this->app['session.store']->getId())->not->toBe($sessionId);
});

it('regenerates the session on popup mode callback login', function () {
    $provider = providerFor(DiscordProvider::class, 'discord');
    LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);
    $this->withSession(popupSessionFor());
    $sessionId = $this->app['session.store']->getId();

    $this->get(route('login.return', 'discord'));

    expect($this->app['session.store']->getId())->not->toBe($sessionId);
});

it('regenerates the session on redirect callback login and keeps the intended url', function () {
    $provider = providerFor(DiscordProvider::class, 'discord');
    LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);
    $this->withSession(['url.intended' => '/parties']);
    $sessionId = $this->app['session.store']->getId();

    $this->get(route('login.return', 'discord'))->assertRedirect('/parties');

    expect($this->app['session.store']->getId())->not->toBe($sessionId);
});

it('ignores a popup nonce that is stale', function (string $scenario) {
    $provider = providerFor(DiscordProvider::class, 'discord');
    LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);
    $session = popupSessionFor($scenario === 'mismatch' ? 'steam' : 'discord');
    if ($scenario === 'expired') {
        $this->travel(11)->minutes();
    }

    $this->withSession($session)->get(route('login.return', 'discord'))->assertRedirect(route('home'));

    expect(session(PopupLoginSession::KEY))->toBeNull();
})->with(['expired', 'mismatch']);

it('does not hijack a normal redirect login after an abandoned popup', function () {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'new@example.com', ['verified' => true]);

    $this->get(popupStartUrl());
    $this->get(route('login.redirect', 'discord'));
    $this->get(route('login.return', 'discord'))->assertRedirect(route('home'));

    $this->assertAuthenticated();
});

it('rejects a code after it has expired', function () {
    $user = User::factory()->create();
    $code = handoffCodeFor($user);
    $this->travel(121)->seconds();

    $this->post(route('login.popup.redeem'), ['code' => $code])
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', 'Unable to log in');

    $this->assertGuest();
});

it('rejects a code for a user suspended after it was issued', function () {
    $user = User::factory()->create();
    $code = handoffCodeFor($user);
    $user->forceFill(['suspended' => true])->save();

    $this->post(route('login.popup.redeem'), ['code' => $code])
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorMessage', 'Your account has been suspended');

    $this->assertGuest();
});

it('stores only a hash of the handoff code', function () {
    $user = User::factory()->create();
    $code = handoffCodeFor($user);

    expect(Cache::has('login-handoff:'.$code))->toBeFalse()
        ->and(Cache::has('login-handoff:'.hash('sha256', $code)))->toBeTrue();
});

it('writes no cache key when a code that was never issued is redeemed', function () {
    $code = str_repeat('b', 64);

    expect(app(LoginHandoff::class)->redeem($code))->toBeNull()
        ->and(Cache::has('login-handoff-used:'.hash('sha256', $code)))->toBeFalse()
        ->and(Cache::has('login-handoff:'.hash('sha256', $code)))->toBeFalse();
});

it('refuses a suspended user when the popup responder is already signed in', function () {
    $user = User::factory()->create(['suspended' => true]);
    $responder = new PopupLoginResponder(PopupLoginSession::start(POPUP_NONCE, 'discord'), app(LoginHandoff::class), app(UserSignIn::class));

    $props = $responder->alreadySignedIn(request(), $user)->toResponse(request())->getOriginalContent()->getData()['page']['props'];

    expect($props['status'])->toBe('error')
        ->and($props['code'])->toBeNull()
        ->and($props['message'])->toBe('Your account has been suspended');
});

it('parses a popup session at the boundary', function (mixed $stored) {
    expect(PopupLoginSession::fromSession($stored))->toBeNull();
})->with([
    'null' => [null],
    'string' => ['abc'],
    'missing provider' => [['nonce' => POPUP_NONCE, 'expires_at' => 1]],
    'bad nonce' => [['nonce' => 'short', 'provider' => 'discord', 'expires_at' => 1]],
    'string expiry' => [['nonce' => POPUP_NONCE, 'provider' => 'discord', 'expires_at' => 'soon']],
]);

it('round trips a popup session and checks provider and expiry', function () {
    $popup = PopupLoginSession::start(POPUP_NONCE, 'discord');
    $restored = PopupLoginSession::fromSession($popup->toSession());

    expect($restored?->nonce)->toBe(POPUP_NONCE)
        ->and($restored->isFor('discord'))->toBeTrue()
        ->and($restored->isFor('steam'))->toBeFalse();

    $this->travel(11)->minutes();

    expect($restored->isFor('discord'))->toBeFalse();
});
