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

it('finds the demo track, album and artist for Mr. Brightside', function () {
    enableDemoCatalogue();
    $brightside = $this->demo->track('Mr. Brightside');

    $this->actingAs($this->member->user, 'sanctum')
        ->get(route('parties.search', ['party' => $this->party->code, 'query' => 'Brightside']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $loaded) => $loaded
            ->where('results.view', 'overview')
            ->where('results.tracks.0.id', $brightside->id)
            ->where('results.tracks.0.name', 'Mr. Brightside')));

    $provider = app(DemoMusicProvider::class);
    expect($provider->searchOverview('Hot Fuss', 10)->albums->items[0]->ref->id)->toBe($brightside->albumId)
        ->and($provider->searchOverview('Killers', 10)->artists->items[0]->ref->id)->toBe($brightside->artistId);
});

it('serves the album and artist pages from the catalogue', function () {
    enableDemoCatalogue();
    $brightside = $this->demo->track('Mr. Brightside');
    $this->actingAs($this->member->user, 'sanctum');

    $this->get(route('parties.albums.show', ['party' => $this->party->code, 'album' => $brightside->albumId]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('album.name', 'Hot Fuss')->has('tracks.data', 3));
    $this->get(route('parties.artists.show', ['party' => $this->party->code, 'artist' => $brightside->artistId]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('artist.name', 'The Killers')->has('albums.data', 1));
});

it('lets a member request a demo track through the request endpoint', function () {
    enableDemoCatalogue();
    $brightside = $this->demo->track('Mr. Brightside');
    Sanctum::actingAs($this->member->user);

    $this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => $brightside->id])->assertSuccessful();

    expect(UpcomingSong::query()->where('party_id', $this->party->id)->count())->toBe(1);
});

it('serves real Spotify cover URLs on the artwork allow-list', function () {
    enableDemoCatalogue();
    $cover = app(DemoMusicProvider::class)->getTrack($this->demo->track('Mr. Brightside')->id)->album->imageUrl;

    expect($cover)->toStartWith('https://i.scdn.co/image/')
        ->and(app(ArtworkUrls::class)->isAllowed($cover))->toBeTrue();
});

it('reports the demo now playing track as playing at a fixed position', function () {
    $playback = (new DemoMusicProvider)->currentPlayback();

    expect($playback->isPlaying)->toBeTrue()
        ->and($playback->trackId)->toBe($this->demo->track('Harder, Better, Faster, Stronger')->id)
        ->and($playback->progressMs)->toBe(84000)
        ->and($playback->durationMs)->toBe($this->demo->track('Harder, Better, Faster, Stronger')->durationMs);
});

it('has a real Spotify shaped catalogue', function () {
    $tracks = $this->demo->tracks();

    expect(count($tracks))->toBeGreaterThanOrEqual(30)
        ->and(array_unique(array_map(fn ($track) => $track->albumId, $tracks)))->toHaveCount(14);
    foreach ($tracks as $track) {
        expect($track->id)->toMatch('/^[A-Za-z0-9]{22}$/')
            ->and($track->artistId)->toMatch('/^[A-Za-z0-9]{22}$/')
            ->and($track->coverUrl)->toMatch('#^https://i\.scdn\.co/image/ab67616d0000b273[0-9a-f]{24}$#')
            ->and($track->durationMs)->toBeGreaterThan(60000);
    }
});

it('does not touch the plain fake provider', function () {
    expect(app(FakeMusicProvider::class)->id())->toBe('fake');
});
