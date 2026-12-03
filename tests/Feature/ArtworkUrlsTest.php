<?php

use App\Jobs\DeliverNotification;
use App\Models\Album;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Artwork\ArtworkUrls;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/NotificationFixtures.php';
require_once __DIR__.'/../Support/ArtworkFixtures.php';

it('leaves artwork URLs untouched while the setting is off or missing', function () {
    expect(app(ArtworkUrls::class)->url(SCDN_ARTWORK))->toBe(SCDN_ARTWORK);

    artworkCache(false);

    expect(app(ArtworkUrls::class)->enabled())->toBeFalse()
        ->and(app(ArtworkUrls::class)->url(SCDN_ARTWORK))->toBe(SCDN_ARTWORK);
});

it('rewrites allow-listed artwork to a signed same-origin path when on', function (string $url) {
    artworkCache(true);

    $proxied = app(ArtworkUrls::class)->url($url);

    expect($proxied)->toStartWith('/artwork/')
        ->and($proxied)->not->toContain('scdn')
        ->and(preg_match('#^/artwork/([a-f0-9]{16})/([A-Za-z0-9_-]+)$#', (string) $proxied, $parts))->toBe(1)
        ->and(app(ArtworkUrls::class)->resolve($parts[1], $parts[2]))->toBe($url);
})->with([
    'album' => SCDN_ARTWORK,
    'playlist mosaic' => 'https://mosaic.scdn.co/640/abc',
    'spotify cdn' => 'https://image-cdn-ak.spotifycdn.com/image/abc',
    'fake provider' => 'https://fake.test/albums/1.jpg',
]);

it('passes through empty, disallowed and non-https artwork', function (?string $url) {
    artworkCache(true);

    expect(app(ArtworkUrls::class)->url($url))->toBe($url);
})->with([
    'null' => null,
    'empty' => '',
    'other host' => 'https://evil.example.com/image/abc',
    'lookalike suffix' => 'https://notscdn.co/image/abc',
    'http scheme' => 'http://i.scdn.co/image/abc',
    'userinfo' => 'https://user:pass@i.scdn.co/image/abc',
    'odd port' => 'https://i.scdn.co:8443/image/abc',
]);

it('rejects a forged signature', function () {
    artworkCache(true);
    $encoded = rtrim(strtr(base64_encode(SCDN_ARTWORK), '+/', '-_'), '=');

    expect(app(ArtworkUrls::class)->resolve(str_repeat('0', 16), $encoded))->toBeNull();
});

it('rewrites album artwork in API payloads when on', function () {
    $album = Album::factory()->create(['image_url' => SCDN_ARTWORK]);

    expect($album->toApi()['image_url'])->toBe(SCDN_ARTWORK);

    artworkCache(true);

    expect($album->toApi()['image_url'])->toStartWith('/artwork/');
});

it('keeps the provider URL in Discord webhook payloads even when on', function () {
    Queue::fake();
    notificationResolver();
    Http::fake(['*' => Http::response('', 204)]);
    artworkCache(true);
    $party = dashboardParty();
    $notification = notificationFor($party, ['url' => 'https://discord.com/api/webhooks/123/token']);
    $played = notificationPlayed($party);
    $played->song->album->forceFill(['image_url' => SCDN_ARTWORK])->save();

    app()->call((new DeliverNotification($notification, $played->id))->handle(...));

    Http::assertSent(fn (Request $request): bool => $request->data()['embeds'][0]['thumbnail']['url'] === SCDN_ARTWORK);
});

it('is seeded off and an admin can toggle it on and back off', function () {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    $role = Role::query()->forceCreate(['code' => 'admin', 'name' => 'Admin']);
    $admin = User::factory()->create(['first_login' => false]);
    $admin->roles()->attach($role);
    Setting::flushRequestCache();

    expect(Setting::query()->where('code', ArtworkUrls::SETTING)->firstOrFail()->name)->toBe('Cache Artwork')
        ->and(app(ArtworkUrls::class)->enabled())->toBeFalse();

    $this->actingAs($admin)->patch(route('admin.settings.update'), adminSettingsPayload([ArtworkUrls::SETTING => true]))->assertRedirect();
    Setting::flushRequestCache();
    expect(app(ArtworkUrls::class)->enabled())->toBeTrue();

    $this->actingAs($admin)->patch(route('admin.settings.update'), adminSettingsPayload([ArtworkUrls::SETTING => false]))->assertRedirect();
    Setting::flushRequestCache();
    expect(app(ArtworkUrls::class)->enabled())->toBeFalse();
});
