<?php

use App\Enums\Purpose;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\Page;
use App\Services\Music\Data\Track;
use App\Services\Music\MusicProviderFactory;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use App\Services\Spotify\SpotifyGateway;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeSpotify;

const VALID_SPOTIFY_ID = '4uLU6hMCjMI75M1A2tKUQC';

beforeEach(function () {
    app(MusicProviderFactory::class)->register('spotify', fn (User $user, Purpose $purpose) => new SpotifyMusicProvider(app(SpotifyGateway::class), $user, $purpose));
    $this->party = Party::factory()->create(['provider_id' => 'spotify', 'active' => true]);
    $provider = SocialProvider::query()->where('code', 'spotify')->first() ?? SocialProvider::factory()->create(['code' => 'spotify']);
    LinkedAccount::factory()->create([
        'user_id' => $this->party->user_id,
        'social_provider_id' => $provider->id,
        'access_token' => 'control-token',
        'refresh_token' => 'refresh',
        'access_token_expires_at' => now()->addHour(),
    ]);
    $this->spotify = FakeSpotify::install();
    $this->withoutVite();
    User::query()->update(['first_login' => false]);
});

it('rejects malformed ids on a Request without calling Spotify', function (string $id) {
    $member = PartyMember::factory()->for($this->party)->for(User::factory())->create();
    Sanctum::actingAs($member->user);

    $this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => $id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('provider_track_id');

    expect($this->spotify->calls)->toBe([]);
})->with(['../me', 'abc?x=', '../me/player/devices', 'abc']);

it('rejects malformed ids on the moderation create page without calling Spotify', function (string $id) {
    $this->actingAs($this->party->user)
        ->get(route('parties.moderation.create', ['party' => $this->party->code, 'track' => $id]))
        ->assertSessionHasErrors('track');

    expect($this->spotify->calls)->toBe([]);
})->with(['../me', 'abc?x=']);

it('looks up valid ids and Spotify URIs', function (string $reference) {
    $this->spotify->respond('getTrack', FakeSpotify::track(VALID_SPOTIFY_ID, 'Real Song'));

    $this->actingAs($this->party->user)
        ->get(route('parties.moderation.create', ['party' => $this->party->code, 'track' => $reference]))
        ->assertOk();

    expect($this->spotify->callsTo('getTrack')[0][0])->toBe(VALID_SPOTIFY_ID);
})->with([
    'bare id' => VALID_SPOTIFY_ID,
    'uri' => 'spotify:track:'.VALID_SPOTIFY_ID,
    'url' => 'https://open.spotify.com/track/'.VALID_SPOTIFY_ID.'?si=abc',
]);

it('refuses malformed ids inside the provider before calling the library', function () {
    $provider = app(MusicProviderFactory::class)->forParty($this->party, Purpose::Control);

    expect($provider->getTrack('../me'))->toBeNull()
        ->and($provider->findTrack('abc?x='))->toBeNull()
        ->and($provider->getAlbum('../me'))->toBeNull()
        ->and($provider->getArtist('../me'))->toBeNull()
        ->and($provider->ownedPlaylist('../me'))->toBeNull()
        ->and($provider->getArtistTopTracks('../me'))->toBe([])
        ->and($provider->getArtistAlbums('../me', 2, 10))->toEqual(new Page([], 0, 2, 10))
        ->and($provider->getPlaylistTracks('../me'))->toBe([])
        ->and(fn () => $provider->clearPlaylist('../me'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $provider->appendToPlaylist(VALID_SPOTIFY_ID, [new Track('spotify', '../me', 'Bad', 1000, false, true, new AlbumRef(VALID_SPOTIFY_ID, 'Album', null), [])]))->toThrow(InvalidArgumentException::class);

    expect($this->spotify->calls)->toBe([]);
});
