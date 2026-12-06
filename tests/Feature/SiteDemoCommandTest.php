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
use App\Services\Music\MusicProviderFactory;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PartyMemberRoleSeeder;

beforeEach(function () {
    $this->seed(PartyMemberRoleSeeder::class);
    config(['demo.catalogue' => true]);
    app()->forgetInstance(MusicProviderFactory::class);
});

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
        ->and(Album::where('image_url', 'not like', 'https://i.scdn.co/image/%')->count())->toBe(0);
});

it('puts a real track into the genuine now playing state with a fixed progress', function () {
    $this->artisan('site:demo')->assertSuccessful();

    $party = Party::where('code', DemoParty::CODE)->firstOrFail();
    $status = app(PlaybackStatus::class)->forParty($party);

    expect($party->song?->name)->toBe('Harder, Better, Faster, Stronger')
        ->and($party->current()?->song_id)->toBe($party->song_id)
        ->and($party->song->album->image_url)->toStartWith('https://i.scdn.co/image/')
        ->and($status->active)->toBeTrue()
        ->and($status->isPlaying)->toBeTrue()
        ->and($status->progressMs)->toBe(84000);
});

it('keeps the now playing track after the poller finds nothing', function () {
    $this->artisan('site:demo')->assertSuccessful();
    $party = Party::where('code', DemoParty::CODE)->firstOrFail();

    app(PlaybackSync::class)->sync($party, force: true);

    expect($party->fresh()->song?->name)->toBe('Harder, Better, Faster, Stronger');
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
    config(['demo.catalogue' => false]);
    app()->forgetInstance(MusicProviderFactory::class);
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('site:demo')->assertFailed();

    expect(Party::count())->toBe(0);
});

it('is not called by the default database seeder', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Party::where('code', DemoParty::CODE)->exists())->toBeFalse();
});
