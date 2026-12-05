<?php

use App\Enums\AiReviewOutcome;
use App\Models\AiReview;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PlayedSong;
use App\Models\SongRating;
use App\Models\UpcomingSong;
use App\Models\Vote;
use App\Providers\PrometheusServiceProvider;
use App\Support\TuningSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Prometheus\CollectorRegistry;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

function enablePartyGaugeEndpoint(): void
{
    config(['prometheus.enabled' => true]);
    app()->forgetInstance(CollectorRegistry::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
}

function activePartyWithTraffic(string $code): Party
{
    $party = Party::factory()->create(['code' => $code]);
    PartyMember::factory()->for($party)->owner()->create();
    PartyMember::factory()->for($party)->banned()->create();
    $waiting = UpcomingSong::factory()->for($party)->create();
    UpcomingSong::factory()->for($party)->create(['flagged_at' => now()]);
    UpcomingSong::factory()->for($party)->create(['queued_at' => now()]);
    Vote::factory()->up()->create(['upcoming_song_id' => $waiting->id]);
    Vote::factory()->up()->create(['upcoming_song_id' => $waiting->id]);
    Vote::factory()->down()->create(['upcoming_song_id' => $waiting->id]);
    $requested = PlayedSong::factory()->for($party)->create(['upcoming_song_id' => $waiting->id]);
    PlayedSong::factory()->for($party)->create();
    SongRating::factory()->create(['played_song_id' => $requested->id, 'value' => 1]);
    AiReview::factory()->for($party)->create(['prompt_tokens' => 100, 'completion_tokens' => 5]);
    AiReview::factory()->for($party)->outcome(AiReviewOutcome::Flag)->create(['prompt_tokens' => 50, 'completion_tokens' => 2]);

    return $party;
}

beforeEach(function () {
    enablePartyGaugeEndpoint();
});

afterEach(function () {
    app()->forgetInstance(CollectorRegistry::class);
});

it('exports each party gauge per recently active party and globally with help text', function () {
    activePartyWithTraffic('ACTIVE');

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('# HELP musicparty_party_requests_total ', false)
        ->assertSee('# TYPE musicparty_party_requests_total gauge', false)
        ->assertSee('musicparty_party_requests_total{party="ACTIVE"} 3', false)
        ->assertSee('musicparty_party_requests_total{party=""} 3', false)
        ->assertSee('musicparty_party_requests_waiting{party="ACTIVE"} 2', false)
        ->assertSee('musicparty_party_requests_flagged{party="ACTIVE"} 1', false)
        ->assertSee('musicparty_party_votes{party="ACTIVE",direction="up"} 2', false)
        ->assertSee('musicparty_party_votes{party="ACTIVE",direction="down"} 1', false)
        ->assertSee('musicparty_party_tracks_sent{party="ACTIVE"} 1', false)
        ->assertSee('musicparty_party_tracks_played{party="ACTIVE",requested="true"} 1', false)
        ->assertSee('musicparty_party_tracks_played{party="ACTIVE",requested="false"} 1', false)
        ->assertSee('musicparty_party_ratings{party="ACTIVE",direction="up"} 1', false)
        ->assertSee('musicparty_party_ratings{party="ACTIVE",direction="down"} 0', false)
        ->assertSee('musicparty_party_members{party="ACTIVE",role="owner"} 1', false)
        ->assertSee('musicparty_party_members{party="ACTIVE",role="banned"} 1', false)
        ->assertSee('musicparty_party_members{party="ACTIVE",role="vip"} 0', false)
        ->assertSee('musicparty_party_ai_reviews{party="ACTIVE",outcome="allow"} 1', false)
        ->assertSee('musicparty_party_ai_reviews{party="ACTIVE",outcome="flag"} 1', false)
        ->assertSee('musicparty_party_ai_review_tokens{party="ACTIVE",kind="prompt"} 150', false)
        ->assertSee('musicparty_party_ai_review_tokens{party="ACTIVE",kind="completion"} 7', false)
        ->assertSee('musicparty_party_votes{party="",direction="up"} 2', false);
});

it('gives a party with no activity inside the window no per-party series but still counts it globally', function () {
    activePartyWithTraffic('STALE');
    $old = now()->subHours(48);
    UpcomingSong::query()->update(['created_at' => $old]);
    Vote::query()->update(['created_at' => $old]);
    PlayedSong::query()->update(['played_at' => $old]);
    SongRating::query()->update(['created_at' => $old]);

    $this->get('/metrics/app')
        ->assertOk()
        ->assertDontSee('party="STALE"', false)
        ->assertSee('musicparty_party_requests_total{party=""} 3', false);
});

it('counts a recent rating alone as activity', function () {
    activePartyWithTraffic('RATED');
    $old = now()->subHours(48);
    UpcomingSong::query()->update(['created_at' => $old]);
    Vote::query()->update(['created_at' => $old]);
    PlayedSong::query()->update(['played_at' => $old]);
    SongRating::query()->update(['created_at' => now()]);

    $this->get('/metrics/app')->assertSee('musicparty_party_requests_total{party="RATED"} 3', false);
});

it('honours the activity window setting', function () {
    activePartyWithTraffic('WINDOWED');
    UpcomingSong::query()->update(['created_at' => now()->subHours(5)]);
    Vote::query()->update(['created_at' => now()->subHours(5)]);
    PlayedSong::query()->update(['played_at' => now()->subHours(5)]);
    SongRating::query()->update(['created_at' => now()->subHours(5)]);
    tuning([TuningSetting::METRICS_PARTY_ACTIVITY_HOURS => 2]);

    $this->get('/metrics/app')->assertDontSee('party="WINDOWED"', false);

    Cache::flush();
    tuning([TuningSetting::METRICS_PARTY_ACTIVITY_HOURS => 6]);

    $this->get('/metrics/app')->assertSee('musicparty_party_requests_total{party="WINDOWED"} 3', false);
});

it('reuses cached values within the cache window without querying', function () {
    activePartyWithTraffic('CACHED');
    $this->get('/metrics/app')->assertSee('musicparty_party_requests_total{party="CACHED"} 3', false);

    UpcomingSong::factory()->for(Party::query()->where('code', 'CACHED')->firstOrFail())->create();
    DB::enableQueryLog();
    $this->get('/metrics/app')->assertSee('musicparty_party_requests_total{party="CACHED"} 3', false);
    $partyQueries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'upcoming_songs') || str_contains($q['query'], 'party_members'));
    DB::disableQueryLog();

    expect($partyQueries)->toHaveCount(0);
});

it('does not query per party', function () {
    activePartyWithTraffic('ONE');
    DB::enableQueryLog();
    $this->get('/metrics/app')->assertOk();
    $withOne = count(DB::getQueryLog());
    DB::flushQueryLog();

    foreach (['TWO', 'THREE', 'FOUR'] as $code) {
        activePartyWithTraffic($code);
    }
    Cache::flush();
    DB::flushQueryLog();
    $this->get('/metrics/app')->assertOk();
    $withFour = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($withFour)->toBe($withOne);
});
