<?php

use App\Services\Artwork\ArtworkFetcher;
use App\Services\Artwork\ArtworkUrls;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/NotificationFixtures.php';
require_once __DIR__.'/../Support/ArtworkFixtures.php';

function artworkPath(string $url = SCDN_ARTWORK): string
{
    return (string) app(ArtworkUrls::class)->url($url);
}

beforeEach(function () {
    Storage::fake('artwork');
    notificationResolver();
    artworkCache(true);
});

it('fetches once, stores on disk and then serves from the cache', function () {
    Http::fake(['i.scdn.co/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg'])]);

    $first = $this->get(artworkPath());
    $second = $this->get(artworkPath());

    $first->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $second->assertOk();
    expect($first->streamedContent())->toBe('JPEGDATA')
        ->and($second->streamedContent())->toBe('JPEGDATA');
    Http::assertSentCount(1);
    expect(Storage::disk('artwork')->allFiles())->toHaveCount(1);
});

it('sends long-lived cache headers and answers conditional requests', function () {
    Http::fake(['i.scdn.co/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg'])]);

    $response = $this->get(artworkPath());

    expect($response->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable')->toContain('public');
    $etag = $response->headers->get('ETag');
    expect($etag)->not->toBeNull();

    $this->get(artworkPath(), ['If-None-Match' => $etag])->assertStatus(304);
});

it('sets no session cookie on artwork responses', function () {
    Http::fake(['i.scdn.co/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/png'])]);

    expect($this->get(artworkPath())->headers->getCookies())->toBe([]);
});

it('404s a bad signature', function () {
    $this->get('/artwork/'.str_repeat('0', 16).'/'.basename(artworkPath()))->assertNotFound();
    Http::assertNothingSent();
});

it('404s a validly signed URL for a host that is not allow-listed', function () {
    $evil = 'https://evil.example.com/a.jpg';
    $encoded = rtrim(strtr(base64_encode($evil), '+/', '-_'), '=');
    $signature = substr(hash_hmac('sha256', $evil, (string) config('app.key')), 0, 16);

    $this->get("/artwork/{$signature}/{$encoded}")->assertNotFound();
    Http::assertNothingSent();
});

it('redirects to the provider and stores nothing when upstream fails', function (Closure $upstream) {
    Http::fake(['i.scdn.co/*' => $upstream]);

    $this->get(artworkPath())->assertRedirect(SCDN_ARTWORK);

    expect(Storage::disk('artwork')->allFiles())->toBe([]);
})->with([
    'not an image' => fn () => fn () => Http::response('<html>', 200, ['Content-Type' => 'text/html']),
    'oversize body' => fn () => fn () => Http::response(str_repeat('x', ArtworkFetcher::MAX_BYTES + 1), 200, ['Content-Type' => 'image/jpeg']),
    'upstream error' => fn () => fn () => Http::response('', 500, ['Content-Type' => 'image/jpeg']),
    'connection failure' => fn () => function (): never {
        throw new ConnectionException('timeout');
    },
]);

it('redirects to the provider without fetching when the setting is off', function () {
    $path = artworkPath();
    artworkCache(false);
    Http::fake();

    $this->get($path)->assertRedirect(SCDN_ARTWORK);

    Http::assertNothingSent();
});

it('refuses to fetch when the guard says the host resolves internally', function () {
    notificationResolver(['i.scdn.co' => ['10.0.0.5']]);
    Http::fake();

    $this->get(artworkPath())->assertRedirect(SCDN_ARTWORK);

    Http::assertNothingSent();
});

it('prunes artwork not refreshed in 30 days', function () {
    $disk = Storage::disk('artwork');
    $disk->put('ab/cd/old.jpg', 'old');
    $disk->put('ab/cd/new.jpg', 'new');
    touch($disk->path('ab/cd/old.jpg'), now()->subDays(31)->getTimestamp());

    $this->artisan('artwork:prune')->assertSuccessful();

    expect($disk->exists('ab/cd/old.jpg'))->toBeFalse()
        ->and($disk->exists('ab/cd/new.jpg'))->toBeTrue();
});
