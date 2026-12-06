<?php

use App\Enums\SettingType;
use App\Http\Middleware\ApplyEmbedPolicy;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Rules\EmbedOriginList;
use App\Support\EmbedPolicy;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
});

function embedAllowList(?string $value): void
{
    $setting = Setting::whereCode(EmbedPolicy::SETTING)->firstOrFail();
    $setting->value = $value;
    $setting->save();
    Setting::flushRequestCache();
}

function responseCookie($response, string $name): Cookie
{
    $cookie = collect($response->headers->getCookies())->first(fn (Cookie $cookie): bool => $cookie->getName() === $name);
    expect($cookie)->not->toBeNull();

    return $cookie;
}

function sessionCookieName(): string
{
    return config('session.cookie');
}

it('seeds the setting as a string with a description', function () {
    $setting = Setting::whereCode(EmbedPolicy::SETTING)->firstOrFail();

    expect($setting->name)->toBe('Sites allowed to embed Music Party')
        ->and($setting->type)->toBe(SettingType::stString)
        ->and($setting->description)->not->toBeEmpty();
});

it('sends no frame policy and keeps lax cookies when the list is empty', function () {
    $response = $this->get(route('login'));

    $response->assertHeaderMissing('Content-Security-Policy');
    foreach ([sessionCookieName(), 'XSRF-TOKEN'] as $name) {
        $cookie = responseCookie($response, $name);
        expect($cookie->getSameSite())->toBe('lax')->and($cookie->isPartitioned())->toBeFalse();
    }
});

it('allows listed sites and issues third-party capable cookies when the list is set', function () {
    embedAllowList("http://lan-portal.local\nhttps://*.example.com, HTTP://LAN-PORTAL.local");

    $response = $this->get(route('login'));

    $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self' http://lan-portal.local https://*.example.com");
    foreach ([sessionCookieName(), 'XSRF-TOKEN'] as $name) {
        $cookie = responseCookie($response, $name);
        expect($cookie->getSameSite())->toBe('none')
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->isPartitioned())->toBeTrue();
    }
});

it('keeps the configured cookies over plain http on a lan hostname so logins still work', function () {
    embedAllowList('http://lan-portal.local');

    $response = $this->get('http://musicparty.lan/login');

    $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self' http://lan-portal.local");
    $cookie = responseCookie($response, sessionCookieName());
    expect($cookie->getSameSite())->toBe('lax')->and($cookie->isPartitioned())->toBeFalse();
});

it('issues third-party capable cookies over https', function () {
    embedAllowList('http://lan-portal.local');

    $cookie = responseCookie($this->get('https://musicparty.example.com/login'), sessionCookieName());

    expect($cookie->getSameSite())->toBe('none')->and($cookie->isSecure())->toBeTrue()->and($cookie->isPartitioned())->toBeTrue();
});

it('issues third-party capable cookies under the octane config sandbox', function () {
    app('session');
    app()->instance('config', clone app('config'));
    embedAllowList('http://lan-portal.local');

    $response = $this->get('https://musicparty.example.com/login');

    foreach ([sessionCookieName(), 'XSRF-TOKEN'] as $name) {
        $cookie = responseCookie($response, $name);
        expect($cookie->getSameSite())->toBe('none')
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->isPartitioned())->toBeTrue();
    }
});

it('keeps the configured cookies for an empty list and for plain http under the octane config sandbox', function () {
    app('session');
    app()->instance('config', clone app('config'));

    $empty = $this->get('https://musicparty.example.com/login');
    embedAllowList('http://lan-portal.local');
    $plain = $this->get('http://musicparty.lan/login');

    foreach ([$empty, $plain] as $response) {
        foreach ([sessionCookieName(), 'XSRF-TOKEN'] as $name) {
            $cookie = responseCookie($response, $name);
            expect($cookie->getSameSite())->toBe('lax')->and($cookie->isPartitioned())->toBeFalse();
        }
    }
});

it('does not write session settings to config while handling a request', function () {
    embedAllowList('http://lan-portal.local');
    $before = config('session');

    $this->get('https://musicparty.example.com/login');

    expect(config('session'))->toBe($before);
});

it('serves the laravel 404 without a frame policy when the database is unavailable', function () {
    embedAllowList('http://lan-portal.local');
    Cache::flush();
    Setting::flushRequestCache();
    $default = config('database.default');
    config(['database.connections.unavailable' => ['driver' => 'sqlite', 'database' => '/nonexistent/musicparty.sqlite', 'prefix' => '']]);
    config(['database.default' => 'unavailable']);

    try {
        $response = $this->get('/app/smoke-key?protocol=7');
    } finally {
        config(['database.default' => $default]);
        DB::purge('unavailable');
    }

    $response->assertNotFound()->assertHeaderMissing('Content-Security-Policy');
    expect(responseCookie($response, sessionCookieName())->getSameSite())->toBe('lax');
});

it('restores the configured cookie policy when the list is cleared between requests', function () {
    embedAllowList('http://lan-portal.local');
    expect(responseCookie($this->get(route('login')), sessionCookieName())->getSameSite())->toBe('none');

    embedAllowList(null);
    $response = $this->get(route('login'));

    $response->assertHeaderMissing('Content-Security-Policy');
    $cookie = responseCookie($response, sessionCookieName());
    expect($cookie->getSameSite())->toBe('lax')->and($cookie->isPartitioned())->toBeFalse();
});

it('leaves an existing policy untouched when the list is empty', function () {
    Route::middleware(ApplyEmbedPolicy::class)->get('/_csp/plain', fn () => response('ok')->header('Content-Security-Policy', "default-src 'self'"));

    $this->get('/_csp/plain')->assertHeader('Content-Security-Policy', "default-src 'self'");
});

it('appends frame-ancestors to an existing policy and leaves one that has it', function () {
    embedAllowList('http://lan-portal.local');
    Route::middleware(ApplyEmbedPolicy::class)->group(function () {
        Route::get('/_csp/plain', fn () => response('ok')->header('Content-Security-Policy', "default-src 'self';"));
        Route::get('/_csp/framed', fn () => response('ok')->header('Content-Security-Policy', "frame-ancestors 'none'"));
    });

    $this->get('/_csp/plain')->assertHeader('Content-Security-Policy', "default-src 'self'; frame-ancestors 'self' http://lan-portal.local");
    $this->get('/_csp/framed')->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
});

it('validates embed origin lists', function (string $value, bool $valid) {
    $failures = [];
    (new EmbedOriginList)->validate('embed', $value, function (string $message) use (&$failures): void {
        $failures[] = $message;
    });

    expect($failures === [])->toBe($valid);
})->with([
    'single origin' => ['https://portal.example.com', true],
    'with port' => ['http://lan-portal.local:8080', true],
    'wildcard' => ['https://*.example.com', true],
    'several' => ["http://a.local\nhttps://b.example.com, https://*.c.example", true],
    'blank' => ['', true],
    'path' => ['https://portal.example.com/app', false],
    'self keyword' => ["'self'", false],
    'star' => ['*', false],
    'javascript scheme' => ['javascript:alert(1)', false],
    'semicolon' => ['https://a.example.com;script-src', false],
    'quote' => ["https://a.example.com'", false],
    'bare host' => ['portal.example.com', false],
    'one bad among good' => ['https://a.example.com https://b.example.com/x', false],
]);

it('lets an admin save the setting and rejects invalid origins', function () {
    $role = Role::query()->forceCreate(['code' => 'admin', 'name' => 'Admin']);
    $admin = User::factory()->create(['first_login' => false]);
    $admin->roles()->attach($role);

    $payload = Setting::query()->where('type', '!=', SettingType::stBoolean)->get()->mapWithKeys(fn (Setting $setting): array => [$setting->code => $setting->value])->all();

    $this->actingAs($admin)->patch(route('admin.settings.update'), [...$payload, EmbedPolicy::SETTING => "'self'"])
        ->assertSessionHasErrors(EmbedPolicy::SETTING);

    $this->actingAs($admin)->patch(route('admin.settings.update'), [...$payload, EmbedPolicy::SETTING => 'http://lan-portal.local, https://*.example.com'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.index'));

    Setting::flushRequestCache();
    expect(app(EmbedPolicy::class)->allowedOrigins())->toBe(['http://lan-portal.local', 'https://*.example.com']);
});

it('shares whether a frame can sign in on this request', function (?string $list, string $url, bool $expected) {
    embedAllowList($list);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('canSignInInFrame', $expected));
})->with([
    'https and listed' => ['https://portal.example', 'https://musicparty.test/login', true],
    'https and empty list' => [null, 'https://musicparty.test/login', false],
    'plain http and listed' => ['https://portal.example', 'http://musicparty.test/login', false],
    'localhost http and listed' => ['https://portal.example', 'http://localhost/login', true],
]);
