<?php

use App\Exceptions\SocialProviderException;
use App\Http\Controllers\UserController;
use App\Http\Responses\Login\RedirectLoginResponder;
use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Models\LinkedAccount;
use App\Models\User;
use App\Providers\PrometheusServiceProvider;
use App\Services\LoginHandoff;
use App\Services\SignInMetrics;
use App\Services\SocialProviders\DiscordProvider;
use App\Support\PopupLoginSession;
use Database\Seeders\RolesSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Prometheus\CollectorRegistry;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

const SIGN_IN_NONCE = 'abcdef0123456789abcdef0123456789';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesSeeder::class);
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
});

function enableUserGaugeEndpoint(): void
{
    config(['prometheus.enabled' => true, 'app.version' => '9.9.9']);
    app()->forgetInstance(CollectorRegistry::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
}

afterEach(function () {
    app()->forgetInstance(CollectorRegistry::class);
    app(CollectorRegistry::class)->wipeStorage();
});

/**
 * @return array<string, int> every logins_total series that was incremented, keyed "method/result"
 */
function recordedLogins(FakeMetricsRecorder $metrics, string $provider = 'discord'): array
{
    $recorded = [];
    foreach ([SignInMetrics::METHOD_REDIRECT, SignInMetrics::METHOD_POPUP] as $method) {
        foreach ([
            SignInMetrics::SUCCESS,
            SignInMetrics::SUSPENDED,
            SignInMetrics::PROVIDER_DISABLED,
            SignInMetrics::PROVIDER_ERROR,
            SignInMetrics::FAILED,
        ] as $result) {
            $count = $metrics->incrementTotal('logins_total', ['provider' => $provider, 'method' => $method, 'result' => $result]);
            if ($count > 0) {
                $recorded["{$method}/{$result}"] = $count;
            }
        }
    }

    return $recorded;
}

function signInPopupSession(string $provider = 'discord'): array
{
    return [PopupLoginSession::KEY => PopupLoginSession::start(SIGN_IN_NONCE, $provider)->toSession()];
}

function discordAccount(bool $suspended = false): LinkedAccount
{
    $provider = providerFor(DiscordProvider::class, 'discord');
    $account = LinkedAccount::factory()->create(['social_provider_id' => $provider->id, 'external_id' => 'd1']);
    if ($suspended) {
        $account->user->forceFill(['suspended' => true])->save();
    }

    return $account;
}

it('counts a successful redirect login exactly once', function () {
    discordAccount();
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);

    $this->get(route('login.return', 'discord'))->assertRedirect(route('home'));

    expect(recordedLogins($this->metrics))->toBe(['redirect/success' => 1]);
});

it('counts a successful popup login with the popup method', function () {
    discordAccount();
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);

    $this->withSession(signInPopupSession())->get(route('login.return', 'discord'))->assertOk();

    expect(recordedLogins($this->metrics))->toBe(['popup/success' => 1]);
});

it('counts a suspended user in both methods', function (bool $popup) {
    discordAccount(suspended: true);
    fakeRemoteUser('d1', null);

    $popup
        ? $this->withSession(signInPopupSession())->get(route('login.return', 'discord'))
        : $this->get(route('login.return', 'discord'));

    expect(recordedLogins($this->metrics))->toBe([($popup ? 'popup' : 'redirect').'/suspended' => 1]);
    $this->assertGuest();
})->with([[false], [true]]);

it('counts a disabled provider at the callback and at the start', function () {
    providerFor(DiscordProvider::class, 'discord')->forceFill(['enabled' => false])->save();
    fakeRemoteUser('d1', 'a@example.com');

    $this->get(route('login.return', 'discord'));
    $this->withSession(signInPopupSession())->get(route('login.return', 'discord'));
    $this->get(route('login.redirect', 'discord'));
    $this->get(route('login.popup.start', ['socialprovider' => 'discord', 'nonce' => SIGN_IN_NONCE]));

    expect(recordedLogins($this->metrics))->toBe([
        'redirect/provider_disabled' => 2,
        'popup/provider_disabled' => 2,
    ]);
});

it('counts auth-disabled providers as provider_disabled', function () {
    providerFor(DiscordProvider::class, 'discord')->forceFill(['auth_enabled' => false])->save();

    $this->get(route('login.redirect', 'discord'));

    expect(recordedLogins($this->metrics))->toBe(['redirect/provider_disabled' => 1]);
});

it('counts a provider rejection and a generic exception as provider_error', function (Throwable $failure) {
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d1', 'a@example.com', failure: $failure);

    $this->get(route('login.return', 'discord'))->assertRedirect(route('login'));
    $this->withSession(signInPopupSession())->get(route('login.return', 'discord'))->assertOk();

    expect(recordedLogins($this->metrics))->toBe(['redirect/provider_error' => 1, 'popup/provider_error' => 1]);
    $this->assertGuest();
})->with([
    'provider exception' => [fn () => new SocialProviderException('Provider said no')],
    'generic exception' => [fn () => new RuntimeException('boom')],
]);

it('counts a callback where the provider yields no user as failed', function () {
    $provider = providerFor(DiscordProvider::class, 'discord');
    $stub = Mockery::mock($provider)->makePartial();
    $stub->shouldReceive('user')->once()->andReturn(null);

    $request = Request::create('/login/discord/return');
    $request->setLaravelSession(app('session.store'));
    app(UserController::class)->login_return($request, $stub, app(RedirectLoginResponder::class), app(SignInMetrics::class));

    expect(recordedLogins($this->metrics))->toBe(['redirect/failed' => 1]);
});

it('does not count a callback for a user who is already signed in', function () {
    $account = discordAccount();
    fakeRemoteUser('d1', 'a@example.com');

    $this->actingAs($account->user)->get(route('login.return', 'discord'));

    expect(recordedLogins($this->metrics))->toBe([]);
});

it('counts handoff codes as issued then redeemed', function () {
    $user = User::factory()->create(['first_login' => false]);
    $handoff = app(LoginHandoff::class);

    $code = $handoff->issue($user);
    $handoff->redeem($code);

    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'issued'], 1);
    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'redeemed'], 1);
    expect($this->metrics->incrementTotal('handoff_codes_total', ['result' => 'rejected']))->toBe(0);
});

it('counts handoff codes issued on a popup callback and redeemed over http', function () {
    discordAccount();
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);
    $issued = null;

    $this->withSession(signInPopupSession())->get(route('login.return', 'discord'))
        ->assertInertia(function ($page) use (&$issued): void {
            $page->where('code', function ($code) use (&$issued) {
                $issued = $code;

                return true;
            })->etc();
        });
    auth()->logout();
    $this->post(route('login.popup.redeem'), ['code' => $issued])->assertRedirect(route('home'));

    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'issued'], 1);
    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'redeemed'], 1);
});

it('counts replayed, wrong-length and orphaned handoff codes as rejected', function () {
    $handoff = app(LoginHandoff::class);
    $user = User::factory()->create(['first_login' => false]);

    $replayed = $handoff->issue($user);
    $handoff->redeem($replayed);
    expect($handoff->redeem($replayed))->toBeNull();

    expect($handoff->redeem('short'))->toBeNull();

    $orphaned = $handoff->issue($user);
    $user->delete();
    expect($handoff->redeem($orphaned))->toBeNull();

    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'issued'], 2);
    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'redeemed'], 1);
    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'rejected'], 3);
});

it('counts an unknown well-formed code posted to redeem as rejected', function () {
    $this->post(route('login.popup.redeem'), ['code' => str_repeat('a', 64)])->assertRedirect(route('login'));

    $this->metrics->assertIncremented('handoff_codes_total', ['result' => 'rejected'], 1);
});

it('exposes user gauges with help text on the metrics endpoint', function () {
    enableUserGaugeEndpoint();
    User::factory()->create(['last_login' => now()->subHour()]);
    User::factory()->create(['last_login' => now()->subDays(3)]);
    User::factory()->create(['last_login' => now()->subMinutes(5), 'suspended' => true]);
    User::factory()->create(['last_login' => null]);

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('# HELP musicparty_users Users by state', false)
        ->assertSee('# TYPE musicparty_users gauge', false)
        ->assertSee('musicparty_users{state="total"} 4', false)
        ->assertSee('musicparty_users{state="signed_in_24h"} 2', false)
        ->assertSee('musicparty_users{state="suspended"} 1', false);
});

it('caches the user gauges briefly', function () {
    enableUserGaugeEndpoint();
    User::factory()->create();
    $this->get('/metrics/app')->assertSee('musicparty_users{state="total"} 1', false);

    User::factory()->create();
    $this->get('/metrics/app')->assertSee('musicparty_users{state="total"} 1', false);

    Cache::forget('metrics:user-gauges');
    $this->get('/metrics/app')->assertSee('musicparty_users{state="total"} 2', false);
});
