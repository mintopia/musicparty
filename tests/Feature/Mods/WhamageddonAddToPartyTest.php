<?php

use App\Models\Party;
use App\Models\PartyModSetting;
use App\Models\PlayedSong;
use App\Models\UpcomingSong;
use App\Mods\ModExtensions;
use App\Mods\Whamageddon\Whamageddon;
use App\Services\ModDataStore;
use App\Services\ModSettingsStore;
use Tests\Support\WhamageddonFixtures;

beforeEach(function () {
    $this->fake = WhamageddonFixtures::fake();
    WhamageddonFixtures::install();
});

it('adds the configured track to the party on enable', function () {
    $party = WhamageddonFixtures::party(['track' => WhamageddonFixtures::TRACK_ID]);

    new Whamageddon($party)->enable();

    $upcoming = $party->upcoming()->sole();
    expect($upcoming->song->provider_track_id)->toBe(WhamageddonFixtures::TRACK_ID)
        ->and($upcoming->user_id)->toBeNull()
        ->and(app(ModDataStore::class)->all($upcoming, 'whamageddon'))->toEqual(['fallback_override' => 'Whamageddon', 'css_classes' => 'whamageddon'])
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($upcoming->id)
        ->and($this->fake->callsTo('getTrack'))->toBe([[WhamageddonFixtures::TRACK_ID]]);
});

it('pins that a newly created upcoming keeps score_adjustment 0 because the guard compares a null attribute to 0', function () {
    $party = WhamageddonFixtures::party();

    new Whamageddon($party)->enable();

    expect($party->upcoming()->sole()->score_adjustment)->toBe(0);
});

it('uses the overridden fallback name and css classes', function () {
    $party = WhamageddonFixtures::party(['fallback_name' => 'Wham', 'css_classes' => 'a b']);

    new Whamageddon($party)->enable();

    $upcoming = $party->upcoming()->sole();
    expect(app(ModDataStore::class)->all($upcoming, 'whamageddon'))->toEqual(['fallback_override' => 'Wham', 'css_classes' => 'a b']);
});

it('adds nothing when the spotify id is null', function () {
    $party = WhamageddonFixtures::party(['track' => null]);

    new Whamageddon($party)->enable();

    expect($party->upcoming()->count())->toBe(0)
        ->and($this->fake->callsTo('getTrack'))->toBe([]);
});

it('adds nothing when the music provider has no such track', function () {
    $party = WhamageddonFixtures::party(['track' => 'missing-track']);

    new Whamageddon($party)->enable();

    expect($party->upcoming()->count())->toBe(0)
        ->and($this->fake->callsTo('getTrack'))->toHaveCount(1);
});

it('does nothing on enable when an upcoming song is already tracked', function () {
    $party = WhamageddonFixtures::party();
    $existing = WhamageddonFixtures::upcoming($party);

    new Whamageddon($party)->enable();

    expect($party->upcoming()->count())->toBe(1)
        ->and($existing->fresh()->score_adjustment)->toBe(0)
        ->and($this->fake->callsTo('getTrack'))->toBe([]);
});

it('reuses an existing unqueued upcoming for the same track', function () {
    $party = WhamageddonFixtures::party(['track' => WhamageddonFixtures::TRACK_ID]);
    $existing = WhamageddonFixtures::upcoming($party, ['user_id' => null], track: false);

    new Whamageddon($party)->enable();

    $upcoming = $party->upcoming()->sole();
    expect($upcoming->id)->toBe($existing->id)
        ->and($upcoming->score_adjustment)->toBe(1)
        ->and(app(ModDataStore::class)->get($upcoming, 'whamageddon', 'css_classes'))->toBe('whamageddon')
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($existing->id)
        ->and($this->fake->callsTo('getTrack'))->toBe([]);
});

it('does not reuse an existing queued upcoming and creates a new row', function () {
    $party = WhamageddonFixtures::party(['track' => WhamageddonFixtures::TRACK_ID]);
    $queued = WhamageddonFixtures::upcoming($party, ['queued_at' => now()], track: false);

    new Whamageddon($party)->enable();

    expect($party->upcoming()->count())->toBe(2);
    $new = $party->upcoming()->whereKeyNot($queued->id)->sole();
    expect(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($new->id);
});

it('deletes the upcoming song and the upcoming_song_id setting on disable', function () {
    $party = WhamageddonFixtures::party();
    new Whamageddon($party)->enable();
    $id = $party->upcoming()->sole()->id;

    new Whamageddon($party)->disable();

    expect(UpcomingSong::find($id))->toBeNull()
        ->and(PartyModSetting::whereParty_id($party->id)->whereHas('setting', fn ($q) => $q->where('code', 'upcoming_song_id'))->exists())->toBeFalse()
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe(0);
});

it('disable is safe when nothing was added', function () {
    $party = WhamageddonFixtures::party();

    new Whamageddon($party)->disable();

    expect($party->upcoming()->count())->toBe(0);
});

it('decorates its request through the decoration contract and not other parties', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'fallback_name' => 'Wham', 'css_classes' => 'a b']);
    $other = WhamageddonFixtures::party();
    new Whamageddon($party)->enable();
    $upcoming = $party->upcoming()->with('song')->sole();

    $decoration = app(ModExtensions::class)->decorationFor($party, $upcoming->song, $upcoming);

    expect($decoration->toArray())->toBe(['displayName' => 'Wham', 'class' => 'a b', 'quietFrom' => 2, 'quietUntil' => 10])
        ->and($upcoming->toApi())->toMatchArray(['fallback_name' => 'Wham', 'css_classes' => 'a b', 'decoration' => ['displayName' => 'Wham', 'class' => 'a b', 'quietFrom' => 2, 'quietUntil' => 10]])
        ->and(app(ModExtensions::class)->decorationFor($other, $upcoming->song, $upcoming))->toBeNull();
});

it('returns no decoration for a request without whamageddon data', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $request = WhamageddonFixtures::upcoming($party);

    expect(app(ModExtensions::class)->decorationFor($party, $request->song, $request))->toBeNull();
});

it('decorates the now-playing payload while the decorated request plays and leaves normal tracks alone', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    new Whamageddon($party)->enable();
    $upcoming = $party->upcoming()->sole();
    $normal = UpcomingSong::factory()->for($party)->create();

    Party::whereKey($party->id)->update(['song_id' => $upcoming->song_id]);
    PlayedSong::factory()->for($party)->create(['song_id' => $upcoming->song_id, 'upcoming_song_id' => $upcoming->id, 'played_at' => now()]);
    $playing = $party->fresh()->getState()->now;

    expect($playing['decoration'])->toBe(['displayName' => 'Whamageddon', 'class' => 'whamageddon', 'quietFrom' => 2, 'quietUntil' => 10])
        ->and($playing['css_classes'])->toBe('whamageddon')
        ->and($playing['fallback_name'])->toBe('Whamageddon');

    Party::whereKey($party->id)->update(['song_id' => $normal->song_id]);
    PlayedSong::factory()->for($party)->create(['song_id' => $normal->song_id, 'upcoming_song_id' => $normal->id, 'played_at' => now()->addSecond()]);

    expect($party->fresh()->getState()->now['decoration'])->toBeNull();
});
