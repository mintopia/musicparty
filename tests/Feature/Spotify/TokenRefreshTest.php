<?php

use App\Enums\Purpose;
use App\Enums\SettingType;
use App\Jobs\PartyUpdate;
use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\ProviderSetting;
use App\Models\Role;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\Music\MusicProviderFactory;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use App\Services\SocialProviders\SpotifyProvider;
use App\Services\Spotify\BackoffRequest;
use App\Services\Spotify\SpotifyBackoffException;
use App\Services\Spotify\SpotifyGateway;
use App\Services\Spotify\SpotifyMetrics;
use App\Services\Spotify\SpotifyRelinkRequiredException;
use Database\Seeders\PartyMemberRoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Two\User as SocialiteUser;
use SpotifyWebAPI\Request;
use SpotifyWebAPI\Session;
use SpotifyWebAPI\SpotifyWebAPIException;
use Tests\Support\FakeSpotify;

function scriptedSession(array $script, ?object &$request = null): Session
{
    $request = new class($script) extends Request
    {
        public int $calls = 0;

        public function __construct(public array $script)
        {
            parent::__construct();
        }

        public function account(string $method, string $uri, $parameters = [], array $headers = []): array
        {
            $this->calls++;
            $outcome = array_shift($this->script);
            if ($outcome instanceof Throwable) {
                throw $outcome;
            }

            return ['body' => $outcome, 'headers' => [], 'status' => 200, 'url' => $uri];
        }
    };

    return new Session('id', 'secret', '', $request);
}

function expiringSpotifyAccount(string $code = 'spotify'): LinkedAccount
{
    $provider = SocialProvider::where('code', $code)->first() ?? SocialProvider::factory()->create(['code' => $code]);

    return LinkedAccount::factory()->create([
        'user_id' => User::factory()->create()->id,
        'social_provider_id' => $provider->id,
        'access_token' => 'old',
        'refresh_token' => 'refresh-1',
        'access_token_expires_at' => now()->addMinute(),
    ]);
}

it('persists a rotated refresh token', function () {
    $account = expiringSpotifyAccount();
    $session = scriptedSession([(object) ['access_token' => 'new', 'expires_in' => 3600, 'refresh_token' => 'refresh-2']]);

    app(SpotifyGateway::class)->refreshToken($account, $session);

    $fresh = $account->fresh();
    expect($fresh->access_token)->toBe('new')
        ->and($fresh->refresh_token)->toBe('refresh-2')
        ->and($fresh->access_token_expires_at->isFuture())->toBeTrue();
});

it('re-reads the token inside the lock and skips a refresh another process already did', function () {
    $account = expiringSpotifyAccount();
    $stale = LinkedAccount::find($account->id);
    LinkedAccount::whereKey($account->id)->first()->forceFill([
        'access_token' => 'already-fresh',
        'access_token_expires_at' => now()->addHour(),
    ])->save();
    $session = scriptedSession([], $request);

    app(SpotifyGateway::class)->refreshToken($stale, $session);

    expect($request->calls)->toBe(0)
        ->and($session->getAccessToken())->toBe('already-fresh');
});

it('holds the per-account lock while calling Spotify', function () {
    $account = expiringSpotifyAccount();
    $heldDuringCall = null;
    $request = new class extends Request
    {
        public ?Closure $probe = null;

        public function account(string $method, string $uri, $parameters = [], array $headers = []): array
        {
            ($this->probe)();

            return ['body' => (object) ['access_token' => 'new', 'expires_in' => 3600], 'headers' => [], 'status' => 200, 'url' => $uri];
        }
    };
    $request->probe = function () use ($account, &$heldDuringCall): void {
        $other = Cache::lock("linked-account-refresh:{$account->id}", 5);
        $heldDuringCall = ! $other->get();
    };

    app(SpotifyGateway::class)->refreshToken($account, new Session('id', 'secret', '', $request));

    expect($heldDuringCall)->toBeTrue()
        ->and(Cache::lock("linked-account-refresh:{$account->id}", 5)->get())->toBeTrue();
});

it('treats a refresh without an access token as a failure', function () {
    $account = expiringSpotifyAccount();
    $session = scriptedSession([(object) []]);

    expect(fn () => app(SpotifyGateway::class)->refreshToken($account, $session))->toThrow(SpotifyWebAPIException::class);
    expect($account->fresh()->needsRelink())->toBeFalse();
});

function authError(string $error, int $status): SpotifyWebAPIException
{
    $e = new SpotifyWebAPIException('error_description', $status);
    $e->setReason($error);

    return $e;
}

it('marks the account for re-link on invalid_grant without re-throwing the HTTP error', function (int $status) {
    $account = expiringSpotifyAccount();
    $session = scriptedSession([authError('invalid_grant', $status)]);

    expect(fn () => app(SpotifyGateway::class)->refreshToken($account, $session))->toThrow(SpotifyRelinkRequiredException::class);

    expect($account->fresh()->needsRelink())->toBeTrue();
})->with([400, 401]);

it('re-throws and does not flag for re-link on invalid_client', function (int $status) {
    $account = expiringSpotifyAccount();
    $session = scriptedSession([authError('invalid_client', $status)]);

    expect(fn () => app(SpotifyGateway::class)->refreshToken($account, $session))->toThrow(SpotifyWebAPIException::class);

    expect($account->fresh()->needsRelink())->toBeFalse();
})->with([400, 401]);

it('reads the OAuth error code from the response body into the exception reason', function () {
    $request = new class extends BackoffRequest
    {
        public function __construct()
        {
            parent::__construct('spotify');
        }

        public function fail(string $body, int $status): void
        {
            $this->handleResponseError($body, $status);
        }
    };

    try {
        $request->fail('{"error":"invalid_grant","error_description":"Refresh token revoked"}', 400);
    } catch (SpotifyWebAPIException $e) {
        expect($e->getReason())->toBe('invalid_grant');
    }
});

it('does not call Spotify again once the account needs re-link', function () {
    $account = expiringSpotifyAccount();
    $account->forceFill(['needs_relink_at' => now()])->save();
    $session = scriptedSession([], $request);

    expect(fn () => app(SpotifyGateway::class)->refreshToken($account, $session))->toThrow(SpotifyRelinkRequiredException::class);
    expect($request->calls)->toBe(0);
});

it('skips flagged accounts in the minute refresh command', function () {
    $account = expiringSpotifyAccount();
    $account->forceFill(['needs_relink_at' => now()])->save();

    $this->artisan('party:refreshaccesstokens')->doesntExpectOutputToContain('Refreshing')->assertSuccessful();
});

it('stops the poll chain and the fallback for a party that needs re-link', function () {
    app(MusicProviderFactory::class)->register('spotify', fn (User $user, Purpose $purpose) => new SpotifyMusicProvider(app(SpotifyGateway::class), $user, $purpose));
    Queue::fake();
    $account = expiringSpotifyAccount();
    $account->forceFill(['needs_relink_at' => now()])->save();
    $party = Party::factory()->create(['user_id' => $account->user_id]);
    $party->forceFill(['active' => true, 'poll' => true, 'last_updated_at' => null])->saveQuietly();

    new PartyUpdate($party->fresh())->handle();
    $this->artisan('party:fallback')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('shows the re-link banner to managers but not guests, and re-linking clears it', function () {
    app(MusicProviderFactory::class)->register('spotify', fn (User $user, Purpose $purpose) => new SpotifyMusicProvider(app(SpotifyGateway::class), $user, $purpose));
    $this->withoutVite();
    $this->seed(PartyMemberRoleSeeder::class);
    $account = expiringSpotifyAccount();
    $account->forceFill(['needs_relink_at' => now()])->save();
    $account->user->forceFill(['first_login' => false])->save();
    $party = Party::factory()->create(['user_id' => $account->user_id]);

    $this->actingAs(User::factory()->create(['first_login' => false]))->get(route('parties.show', $party->code))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Parties/Show')->where('spotifyNeedsRelink', false));
    $this->actingAs($account->user)->get(route('parties.show', $party->code))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Parties/Show')->where('spotifyNeedsRelink', false));
    $account->user->roles()->attach(Role::query()->forceCreate(['code' => 'create-party', 'name' => 'Create party']));
    $account->user->unsetRelation('roles');
    $this->actingAs($account->user)->get(route('parties.show', $party->code))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Parties/Show')->where('spotifyNeedsRelink', true));

    $remote = new SocialiteUser;
    $remote->token = 'tok';
    $remote->refreshToken = 'ref';
    $provider = app(SpotifyProvider::class);
    new ReflectionMethod($provider, 'updateAccount')->invoke($provider, $account, $remote);
    $account->save();

    $this->actingAs($account->user)->get(route('parties.show', $party->code))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Parties/Show')->where('spotifyNeedsRelink', false));
});

it('falls back to the control account when the search account needs re-link', function () {
    $fake = FakeSpotify::install();
    $control = expiringSpotifyAccount();
    foreach (['client_id', 'client_secret'] as $code) {
        $setting = new ProviderSetting;
        $setting->forceFill(['code' => $code, 'name' => $code, 'type' => SettingType::stString, 'value' => 'test']);
        $setting->provider()->associate($control->provider);
        $setting->save();
    }
    $control->forceFill(['access_token_expires_at' => now()->addHour()])->save();
    $search = LinkedAccount::factory()->create([
        'user_id' => $control->user_id,
        'social_provider_id' => SocialProvider::factory()->create(['code' => 'spotifysearch'])->id,
        'needs_relink_at' => now(),
    ]);
    $party = Party::factory()->create(['user_id' => $control->user_id]);

    $api = app(SpotifyGateway::class)->searchClient($party->user);

    expect($api)->toBe($fake)->and($search->fresh()->needsRelink())->toBeTrue();
});

it('records the shared backoff on a 429 from the accounts service and fails fast while it lasts', function () {
    Cache::forget('spotify:backoff:spotify');
    $account = expiringSpotifyAccount();
    $request = new class extends BackoffRequest
    {
        public int $httpCalls = 0;

        public function __construct()
        {
            parent::__construct('spotify');
        }

        protected function transport(string $method, string $url, string|array|object $parameters, array $headers): array
        {
            $this->httpCalls++;
            throw new SpotifyWebAPIException('rate limited', 429);
        }

        public function getLastResponse(): array
        {
            return ['headers' => ['retry-after' => '9']];
        }
    };
    $session = new Session('id', 'secret', '', $request);
    $gateway = app(SpotifyGateway::class);

    expect(fn () => $gateway->refreshToken($account, $session))->toThrow(SpotifyWebAPIException::class);
    expect(BackoffRequest::backoffRemaining('spotify'))->toBeBetween(8, 9);

    expect(fn () => $gateway->refreshToken($account, $session))->toThrow(SpotifyBackoffException::class);
    expect($request->httpCalls)->toBe(1)->and($account->fresh()->needsRelink())->toBeFalse();
});

it('counts token refreshes by result', function (array $script, string $result) {
    $metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $metrics);
    app()->forgetInstance(SpotifyMetrics::class);

    try {
        app(SpotifyGateway::class)->refreshToken(expiringSpotifyAccount(), scriptedSession($script));
    } catch (Throwable) {
    }

    $metrics->assertIncremented('spotify_token_refreshes_total', ['result' => $result], 1);
})->with([
    'ok' => [[(object) ['access_token' => 'new', 'expires_in' => 3600]], 'ok'],
    'revoked' => [[authError('invalid_grant', 400)], 'revoked'],
    'error' => [[authError('invalid_client', 401)], 'error'],
    'no token' => [[(object) []], 'error'],
]);
