<?php

use App\Models\Party;
use App\Models\UpcomingSong;
use App\Mods\Whamageddon\Whamageddon;
use App\Mods\Whamageddon\WhamageddonMod;
use App\Services\ModDataStore;
use App\Services\ModSettingsStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Support\WhamageddonFixtures;

beforeEach(function () {
    $this->fake = WhamageddonFixtures::fake();
    WhamageddonFixtures::install();
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function whamAt(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'UTC'));
}

it('does nothing for an inactive party', function () {
    $party = WhamageddonFixtures::party(['enabled' => true], active: false);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 12:00:00');

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->score_adjustment)->toBe(0)
        ->and($party->upcoming()->count())->toBe(1);
});

it('does nothing when the mod is not enabled for the party', function () {
    $party = WhamageddonFixtures::party();
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 12:00:00');

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->score_adjustment)->toBe(0);
});

it('applies the hourly upvote only outside the 2AM to 9AM window', function (string $time, bool $skipped) {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt($time);

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->score_adjustment)->toBe($skipped ? 0 : 1);
})->with([
    'hour 0' => ['2026-12-24 00:00:00', false],
    'hour 1' => ['2026-12-24 01:59:59', false],
    'hour 2' => ['2026-12-24 02:00:00', true],
    'hour 5' => ['2026-12-24 05:30:00', true],
    'hour 9' => ['2026-12-24 09:59:59', true],
    'hour 10' => ['2026-12-24 10:00:00', false],
    'hour 15' => ['2026-12-24 15:00:00', false],
    'hour 22' => ['2026-12-24 22:00:00', false],
]);

it('increments the score by score_adjustment and recalculates the score', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 10:00:00');

    $whamageddon = new Whamageddon($party);
    $whamageddon->hourly();
    $whamageddon->hourly();

    $upcoming->refresh();
    expect($upcoming->score_adjustment)->toBe(2)->and($upcoming->score)->toBe(2);
});

it('bumps the score by the configured score_per_hour value', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'score_per_hour' => 5]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 12:00:00');

    new Whamageddon($party)->hourly();

    $upcoming->refresh();
    expect($upcoming->score_adjustment)->toBe(5)->and($upcoming->score)->toBe(5);
});

it('adds the song to the party when there is no upcoming song', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'track' => WhamageddonFixtures::TRACK_ID]);
    whamAt('2026-12-24 12:00:00');

    new Whamageddon($party)->hourly();

    $upcoming = $party->upcoming()->sole();
    expect($upcoming->song->provider_track_id)->toBe(WhamageddonFixtures::TRACK_ID)
        ->and($upcoming->score_adjustment)->toBe(0)
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($upcoming->id);
});

it('adds nothing in the quiet window even when there is no upcoming song', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    whamAt('2026-12-24 04:00:00');

    new Whamageddon($party)->hourly();

    expect($party->upcoming()->count())->toBe(0);
});

it('treats a stale upcoming_song_id as no upcoming song and adds a new one', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'upcoming_song_id' => 99999]);
    whamAt('2026-12-24 12:00:00');

    new Whamageddon($party)->hourly();

    expect($party->upcoming()->count())->toBe(1);
});

it('holds playback until the end of the quiet window', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-25 02:00:00');

    new Whamageddon($party)->hourly();

    $upcoming->refresh();
    expect($upcoming->score_adjustment)->toBe(0)
        ->and($upcoming->getRawOriginal('not_before'))->toBe('2026-12-25 10:00:00');
});

it('does not hold playback outside the quiet window', function (string $time) {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt($time);

    new Whamageddon($party)->hourly();

    $upcoming->refresh();
    expect($upcoming->getRawOriginal('not_before'))->toBeNull()->and($upcoming->score_adjustment)->toBe(1);
})->with(['2026-12-24 22:00:00', '2026-12-24 23:00:00', '2026-12-25 00:00:00', '2026-12-25 01:59:59']);

it('keeps the hold in the quiet window', function (string $time) {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party, ['not_before' => '2026-12-25 10:00:00']);
    whamAt($time);

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->getRawOriginal('not_before'))->toBe('2026-12-25 10:00:00');
})->with(['2026-12-25 02:00:00', '2026-12-25 05:00:00', '2026-12-25 09:00:00']);

it('clears the hold outside the quiet window', function (string $time) {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party, ['not_before' => '2026-12-25 10:00:00']);
    whamAt($time);

    new Whamageddon($party)->hourly();

    $upcoming->refresh();
    expect($upcoming->getRawOriginal('not_before'))->toBeNull()->and($upcoming->score_adjustment)->toBe(1);
})->with(['2026-12-24 23:00:00', '2026-12-25 00:00:00', '2026-12-25 10:00:00', '2026-12-25 18:00:00']);

it('holds until the next day when the quiet window wraps midnight', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'quiet_from_hour' => 22, 'quiet_until_hour' => 6]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 23:00:00');

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->getRawOriginal('not_before'))->toBe('2026-12-25 06:00:00');
});

it('casts not_before to a Carbon instance', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    $upcoming = WhamageddonFixtures::upcoming($party, ['not_before' => '2026-12-25 10:00:00']);

    $fresh = UpcomingSong::find($upcoming->id);

    expect($fresh->not_before)->toBeInstanceOf(Carbon::class)
        ->and($fresh->hasCast('not_before'))->toBeTrue()
        ->and($fresh->hasCast('queued_at'))->toBeTrue();
});

it('waits without re-adding until two hours after the upcoming song was queued', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'track' => WhamageddonFixtures::TRACK_ID]);
    $upcoming = WhamageddonFixtures::upcoming($party, ['queued_at' => '2026-12-24 12:00:00']);
    whamAt('2026-12-24 13:59:59');

    new Whamageddon($party)->hourly();

    expect($party->upcoming()->count())->toBe(1)
        ->and($upcoming->fresh()->score_adjustment)->toBe(0)
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($upcoming->id)
        ->and($this->fake->callsTo('getTrack'))->toBe([]);
});

it('re-adds a new upcoming row two hours after the previous one was queued', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'track' => WhamageddonFixtures::TRACK_ID]);
    $old = WhamageddonFixtures::upcoming($party, ['queued_at' => '2026-12-24 12:00:00']);
    whamAt('2026-12-24 14:00:00');

    new Whamageddon($party)->hourly();

    expect($party->upcoming()->count())->toBe(2);
    $new = $party->upcoming()->whereKeyNot($old->id)->sole();
    expect($new->queued_at)->toBeNull()
        ->and($new->score_adjustment)->toBe(0)
        ->and($new->user_id)->toBeNull()
        ->and($old->fresh()->score_adjustment)->toBe(0)
        ->and(app(ModSettingsStore::class)->value($party->fresh(), 'whamageddon', 'upcoming_song_id'))->toBe($new->id);
});

it('adds a later round without holding it and leaves the old row untouched', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'track' => WhamageddonFixtures::TRACK_ID]);
    $old = WhamageddonFixtures::upcoming($party, ['queued_at' => '2026-12-24 21:00:00']);
    $oldUpdatedAt = $old->fresh()->updated_at;
    whamAt('2026-12-24 23:00:00');

    new Whamageddon($party)->hourly();

    $new = $party->upcoming()->whereKeyNot($old->id)->sole();
    expect($new->not_before)->toBeNull()
        ->and($old->fresh()->getRawOriginal('not_before'))->toBeNull()
        ->and($old->fresh()->updated_at->equalTo($oldUpdatedAt))->toBeTrue();
});

it('holds only the current round in the quiet window', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'track' => WhamageddonFixtures::TRACK_ID]);
    $first = WhamageddonFixtures::upcoming($party, ['queued_at' => '2026-12-24 20:00:00']);
    whamAt('2026-12-24 23:00:00');
    new Whamageddon($party)->hourly();
    $second = $party->upcoming()->whereKeyNot($first->id)->sole();

    whamAt('2026-12-25 03:00:00');
    new Whamageddon($party)->hourly();

    expect($second->fresh()->getRawOriginal('not_before'))->toBe('2026-12-25 10:00:00')
        ->and($first->fresh()->not_before)->toBeNull();
});

it('applies the quiet window in the party timezone', function (string $utc, int $expected) {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    Party::whereKey($party->id)->update(['timezone' => 'America/New_York']);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt($utc);

    new Whamageddon($party->fresh())->hourly();

    expect(config('app.timezone'))->toBe('UTC')
        ->and($upcoming->fresh()->score_adjustment)->toBe($expected);
})->with([
    '09:30 UTC is 04:30 in New York: quiet' => ['2026-12-24 09:30:00', 0],
    '15:30 UTC is 10:30 in New York: active' => ['2026-12-24 15:30:00', 1],
    '03:00 UTC is 22:00 in New York: active' => ['2026-12-25 03:00:00', 1],
]);

it('holds playback until 10AM party time, stored as UTC', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    Party::whereKey($party->id)->update(['timezone' => 'America/New_York']);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-25 08:00:00');

    new Whamageddon($party->fresh())->hourly();

    expect($upcoming->fresh()->getRawOriginal('not_before'))->toBe('2026-12-25 15:00:00');
});

it('does not hold playback at 23:00 UTC when it is only 18:00 party time', function () {
    $party = WhamageddonFixtures::party(['enabled' => true]);
    Party::whereKey($party->id)->update(['timezone' => 'America/New_York']);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 23:00:00');

    new Whamageddon($party->fresh())->hourly();

    expect($upcoming->fresh()->getRawOriginal('not_before'))->toBeNull();
});

it('honours custom quiet hours that wrap midnight', function (string $time, bool $skipped) {
    $party = WhamageddonFixtures::party(['enabled' => true, 'quiet_from_hour' => 22, 'quiet_until_hour' => 6]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt($time);

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->score_adjustment)->toBe($skipped ? 0 : 1);
})->with([
    'hour 21' => ['2026-12-24 21:59:59', false],
    'hour 22' => ['2026-12-24 22:00:00', true],
    'hour 0' => ['2026-12-25 00:30:00', true],
    'hour 5' => ['2026-12-25 05:59:59', true],
    'hour 6' => ['2026-12-25 06:00:00', false],
    'old quiet hour 3 is now active' => ['2026-12-25 12:00:00', false],
]);

it('bumps at every hour when quiet hours are disabled', function (array $settings) {
    $party = WhamageddonFixtures::party(['enabled' => true, ...$settings]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 04:00:00');

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->score_adjustment)->toBe(1);
})->with([
    'toggle off' => [['quiet_hours' => false]],
    'equal start and end' => [['quiet_from_hour' => 5, 'quiet_until_hour' => 5]],
]);

it('does not hold playback overnight when quiet hours are disabled', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'quiet_hours' => false]);
    $upcoming = WhamageddonFixtures::upcoming($party);
    whamAt('2026-12-24 23:00:00');

    new Whamageddon($party)->hourly();

    expect($upcoming->fresh()->not_before)->toBeNull();
});

it('sends the quiet hours with the decoration only while they apply', function () {
    $party = WhamageddonFixtures::party(['enabled' => true, 'quiet_from_hour' => 22, 'quiet_until_hour' => 6]);
    $mod = new WhamageddonMod;
    $request = WhamageddonFixtures::upcoming($party);
    app(ModDataStore::class)->set($request, 'whamageddon', 'css_classes', 'whamageddon');

    expect($mod->decorate($party, $request->song, $request)->toArray())->toMatchArray(['quietFrom' => 22, 'quietUntil' => 6]);

    app(ModSettingsStore::class)->set($party, 'whamageddon', 'quiet_hours', false);

    expect($mod->decorate($party, $request->song, $request)->toArray())->not->toHaveKeys(['quietFrom', 'quietUntil']);
});
