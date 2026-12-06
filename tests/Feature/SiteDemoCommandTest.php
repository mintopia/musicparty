<?php

use App\Models\Album;
use App\Models\Artist;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use App\Services\Demo\DemoParty;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PartyMemberRoleSeeder;

beforeEach(fn () => $this->seed(PartyMemberRoleSeeder::class));

function demoCounts(): array
{
    return [
        Party::count(), User::count(), PartyMember::count(), Artist::count(), Album::count(),
        Song::count(), UpcomingSong::count(), PlayedSong::count(), Vote::count(),
    ];
}

it('creates a demo party with every role, a voted queue, a flagged and a scheduled request and played tracks', function () {
    $this->artisan('site:demo')->assertSuccessful();

    $party = Party::where('code', DemoParty::CODE)->firstOrFail();

    expect($party->members()->with('role')->get()->pluck('role.code')->unique()->sort()->values()->all())
        ->toBe(['banned', 'moderator', 'owner', 'user', 'vip'])
        ->and(UpcomingSong::where('party_id', $party->id)->whereNull('flagged_at')->whereNull('scheduled_for')->where('score', '>', 0)->count())->toBeGreaterThan(1)
        ->and(UpcomingSong::where('party_id', $party->id)->whereNotNull('flagged_at')->count())->toBe(1)
        ->and(UpcomingSong::where('party_id', $party->id)->whereNotNull('scheduled_for')->count())->toBe(1)
        ->and(PlayedSong::where('party_id', $party->id)->count())->toBeGreaterThan(0)
        ->and(Album::where('image_url', 'like', 'data:image/svg+xml;base64,%')->count())->toBeGreaterThan(0);
});

it('converges on the same state when run twice', function () {
    $this->artisan('site:demo')->assertSuccessful();
    $first = demoCounts();
    $scores = UpcomingSong::orderBy('id')->pluck('score')->all();

    $this->artisan('site:demo')->assertSuccessful();

    expect(demoCounts())->toBe($first)
        ->and(UpcomingSong::orderBy('id')->pluck('score')->all())->toBe($scores);
});

it('refuses to run in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('site:demo')->assertFailed();

    expect(Party::count())->toBe(0);
});

it('is not called by the default database seeder', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Party::where('code', DemoParty::CODE)->exists())->toBeFalse();
});
