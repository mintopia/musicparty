<?php

use App\Enums\Purpose;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Artwork\ArtworkUrls;
use App\Services\Demo\DemoCatalogue;
use App\Services\Music\Fake\DemoMusicProvider;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Music\MusicProviderFactory;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Support/PartyPageHelpers.php';

function enableDemoCatalogue(bool $on = true): void
{
    config(['demo.catalogue' => $on]);
    app()->forgetInstance(MusicProviderFactory::class);
}

beforeEach(function () {
    Cache::flush();
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->party = pageSearchParty($this->owner, ['active' => true]);
    $this->member = pageSearchMember($this->party);
    $this->demo = new DemoCatalogue;
});

it('resolves spotify to the demo provider when the flag is on', function () {
    enableDemoCatalogue();

    $provider = app(MusicProviderFactory::class)->forParty($this->party, Purpose::Control);

    expect($provider)->toBeInstanceOf(DemoMusicProvider::class)
        ->and($provider->id())->toBe('spotify');
});

it('leaves spotify on its normal provider when the flag is off', function () {
    enableDemoCatalogue(false);

    expect(app(MusicProviderFactory::class)->forParty($this->party, Purpose::Control))->not->toBeInstanceOf(DemoMusicProvider::class);
});

it('finds the demo track, album and artist for Clutch', function () {
    enableDemoCatalogue();
    $clutch = $this->demo->track('Clutch');

    $this->actingAs($this->member->user, 'sanctum')
        ->get(route('parties.search', ['party' => $this->party->code, 'query' => 'Clutch']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $loaded) => $loaded
            ->where('results.view', 'overview')
            ->where('results.tracks.0.id', $clutch->id)
            ->where('results.tracks.0.name', 'Clutch')));

    $provider = app(DemoMusicProvider::class);
    expect($provider->searchOverview('Sudden', 10)->albums->items[0]->ref->id)->toBe($clutch->albumId)
        ->and($provider->searchOverview('Midnight', 10)->artists->items[0]->ref->id)->toBe($clutch->artistId);
});

it('serves the album and artist pages from the catalogue', function () {
    enableDemoCatalogue();
    $clutch = $this->demo->track('Clutch');
    $this->actingAs($this->member->user, 'sanctum');

    $this->get(route('parties.albums.show', ['party' => $this->party->code, 'album' => $clutch->albumId]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('album.name', 'Sudden Death')->has('tracks.data', 4));
    $this->get(route('parties.artists.show', ['party' => $this->party->code, 'artist' => $clutch->artistId]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('artist.name', 'Midnight Frag')->has('albums.data', 2));
});

it('lets a member request a demo track through the request endpoint', function () {
    enableDemoCatalogue();
    $clutch = $this->demo->track('Clutch');
    Sanctum::actingAs($this->member->user);

    $this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => $clutch->id])->assertSuccessful();

    expect(UpcomingSong::query()->where('party_id', $this->party->id)->count())->toBe(1);
});

it('keeps demo covers as inline data URIs that the artwork check passes through untouched', function () {
    enableDemoCatalogue();
    $cover = app(DemoMusicProvider::class)->getTrack($this->demo->track('Clutch')->id)->album->imageUrl;

    expect($cover)->toStartWith('data:image/svg+xml;base64,')
        ->and(app(ArtworkUrls::class)->url($cover))->toBe($cover);
});

it('does not touch the plain fake provider', function () {
    expect(app(FakeMusicProvider::class)->id())->toBe('fake');
});
