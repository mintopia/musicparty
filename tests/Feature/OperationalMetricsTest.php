<?php

use App\Enums\ArtworkCacheResult;
use App\Enums\FlagOutcome;
use App\Enums\Limiter;
use App\Enums\NotificationResult;
use App\Enums\RequestRefusalReason;
use App\Jobs\DeliverNotification;
use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyNotification;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Providers\PrometheusServiceProvider;
use App\Services\Artwork\ArtworkFetcher;
use App\Services\Artwork\ArtworkUrls;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\QueueSelector;
use App\Services\Requests\RequestMode;
use App\Services\Requests\RequestRule;
use App\Services\Requests\RequestRules;
use App\Services\Requests\Rules\AcceptingRequestsRule;
use App\Services\Requests\Rules\BannedMemberRule;
use App\Services\Requests\Rules\ExplicitRule;
use App\Services\Requests\Rules\MaxLengthRule;
use App\Services\Requests\Rules\MinLengthRule;
use App\Services\Requests\Rules\ModerationRule;
use App\Services\Requests\Rules\NextTrackRule;
use App\Services\Requests\Rules\QueueMixLimitRule;
use App\Services\Requests\Rules\RecentlyPlayedRule;
use App\Services\Requests\Rules\SimilarTrackRule;
use App\Services\Requests\Rules\TooManyRequestsRule;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Prometheus\CollectorRegistry;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;
use Tests\Support\FakeFallbackPlaylist;

require_once __DIR__.'/../Support/NotificationFixtures.php';
require_once __DIR__.'/../Support/ArtworkFixtures.php';

beforeEach(function () {
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
});

function metricsDeliver(PartyNotification $notification, int $subjectId): void
{
    try {
        app()->call([new DeliverNotification($notification, $subjectId), 'handle']);
    } catch (Throwable) {
    }
}

describe('notifications', function () {
    beforeEach(function () {
        Queue::fake();
        notificationResolver();
        $this->party = dashboardParty(['code' => 'MET1']);
        $this->notification = notificationFor($this->party, ['url' => 'https://hooks.example.com/music']);
        $this->played = notificationPlayed($this->party);
    });

    it('counts a delivered notification by event kind', function () {
        Http::fake(['hooks.example.com/*' => Http::response('', 204)]);

        metricsDeliver($this->notification, $this->played->id);

        $this->metrics->assertIncremented('notifications_sent_total', ['kind' => 'track.playing', 'result' => NotificationResult::Sent->value], 1);
    });

    it('counts an HTTP failure', function () {
        Http::fake(['hooks.example.com/*' => Http::response('', 500)]);

        metricsDeliver($this->notification, $this->played->id);

        $this->metrics->assertIncremented('notifications_sent_total', ['kind' => 'track.playing', 'result' => NotificationResult::Failed->value], 1);
    });

    it('counts a connection failure', function () {
        Http::fake(['hooks.example.com/*' => Http::failedConnection()]);

        metricsDeliver($this->notification, $this->played->id);

        $this->metrics->assertIncremented('notifications_sent_total', ['kind' => 'track.playing', 'result' => NotificationResult::Failed->value], 1);
    });

    it('counts an unsafe endpoint as a failure', function () {
        notificationResolver(['hooks.example.com' => ['10.0.0.1']]);

        metricsDeliver($this->notification, $this->played->id);

        $this->metrics->assertIncremented('notifications_sent_total', ['kind' => 'track.playing', 'result' => NotificationResult::Failed->value], 1);
    });
});

describe('request refusals', function () {
    beforeEach(function () {
        app(FakeMusicProvider::class)->withTrack(FakeFallbackPlaylist::track('t1'))->withTrack(FakeFallbackPlaylist::track('t2'));
        $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true]);
        $this->member = PartyMember::factory()->for($this->party)->for(User::factory())->create();
        User::query()->update(['first_login' => false]);
        Sanctum::actingAs($this->member->user);
    });

    it('counts a Request refused by a rule, by reason', function () {
        $this->party->forceFill(['allow_requests' => false])->save();

        $this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => 't1'])->assertStatus(400);

        $this->metrics->assertIncremented('requests_refused_total', ['reason' => RequestRefusalReason::NotAccepting->value], 1);
    });

    it('counts a refusal by the request limit', function () {
        $this->party->forceFill(['max_requests' => 1])->save();
        UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->for($this->member->user)->create(['queued_at' => null]);

        $this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => 't2'])->assertStatus(400);

        $this->metrics->assertIncremented('requests_refused_total', ['reason' => RequestRefusalReason::RequestLimit->value], 1);
    });

    it('does not count refusals from annotating search results', function () {
        $this->party->forceFill(['allow_requests' => false])->save();

        app(RequestRules::class)->check($this->party, $this->member, FakeFallbackPlaylist::track('t1'), RequestMode::Annotate);

        $this->metrics->assertNothingRecorded();
    });

    it('labels every rule with a fixed reason', function () {
        $reasons = array_map(fn (RequestRule $rule): RequestRefusalReason => RequestRefusalReason::fromRule($rule), [
            new AcceptingRequestsRule,
            new TooManyRequestsRule,
            new QueueMixLimitRule,
            new BannedMemberRule,
            new MinLengthRule,
            new MaxLengthRule,
            new ExplicitRule,
            new ModerationRule,
            new SimilarTrackRule,
            new RecentlyPlayedRule,
            new NextTrackRule,
        ]);

        expect($reasons)->not->toContain(RequestRefusalReason::ModRule)
            ->and(array_unique(array_column($reasons, 'value')))->toHaveCount(11);
    });
});

describe('flagged requests', function () {
    beforeEach(function () {
        $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'flag_requests' => true]);
        $this->withoutVite();
        User::query()->update(['first_login' => false]);
        $this->manager = $this->party->user->fresh();
    });

    function metricsFlagged(Party $party): UpcomingSong
    {
        return UpcomingSong::factory()->for($party)->for(Song::factory()->create(['provider_id' => 'fake']))->for(User::factory()->create())->create([
            'queued_at' => null, 'flagged_at' => now(), 'flag_reason' => 'Needs a look',
        ]);
    }

    it('counts approvals', function () {
        $request = metricsFlagged($this->party);

        $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]))->assertRedirect();

        $this->metrics->assertIncremented('flagged_requests_resolved_total', ['decision' => FlagOutcome::Approved->value], 1);
    });

    it('counts rejections', function () {
        $request = metricsFlagged($this->party);

        $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.reject', [$this->party, $request]))->assertRedirect();

        $this->metrics->assertIncremented('flagged_requests_resolved_total', ['decision' => FlagOutcome::Rejected->value], 1);
    });

    it('does not count a resolution that lost the race', function () {
        $request = metricsFlagged($this->party);
        $request->forceFill(['flagged_at' => null])->save();

        $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]));

        expect($this->metrics->incrementTotal('flagged_requests_resolved_total', ['decision' => 'approved']))->toBe(0);
    });
});

describe('rate limits', function () {
    it('counts a hit on each limiter and still throws the default exception', function (string $name, Limiter $limiter) {
        $limit = RateLimiter::limiter($name)(Request::create('/'));

        expect(fn () => ($limit->responseCallback)(Request::create('/'), ['Retry-After' => 5]))->toThrow(ThrottleRequestsException::class);
        $this->metrics->assertIncremented('rate_limit_hits_total', ['limiter' => $limiter->value], 1);
    })->with([
        ['search', Limiter::Search],
        ['requests', Limiter::Requests],
        ['votes', Limiter::Votes],
        ['join', Limiter::Join],
        ['webhook-global', Limiter::Webhooks],
    ]);

    it('counts a real throttled response', function () {
        Cache::flush();
        foreach (range(1, 31) as $_) {
            $this->post(route('parties.join'), ['code' => 'NOPE']);
        }

        $this->metrics->assertIncremented('rate_limit_hits_total', ['limiter' => 'join'], 1);
    });

    it('keeps the default 429 contract, headers included, for JSON and HTML clients', function () {
        Cache::flush();
        foreach (range(1, 30) as $_) {
            $this->post(route('parties.join'), ['code' => 'NOPE']);
        }

        $json = $this->postJson(route('parties.join'), ['code' => 'NOPE'])->assertStatus(429);
        $html = $this->post(route('parties.join'), ['code' => 'NOPE'])->assertStatus(429);

        foreach ([$json, $html] as $response) {
            $response->assertHeader('X-RateLimit-Limit', '30')->assertHeader('X-RateLimit-Remaining', '0');
            expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
        }
        expect($json->json('message'))->toBe('Too Many Attempts.')
            ->and($html->headers->get('Content-Type'))->not->toContain('application/json');
    });

    it('counts a per-party webhook overflow', function () {
        Cache::flush();
        Queue::fake();
        tuning(['webhook-burst' => 1, 'webhook-leak-per-second' => 0.001]);
        $party = Party::factory()->create();
        $url = route('webhooks.parties.soloist', $party);

        $this->postJson($url);
        $this->postJson($url)->assertStatus(429);

        $this->metrics->assertIncremented('rate_limit_hits_total', ['limiter' => 'webhooks'], 1);
    });
});

describe('artwork cache', function () {
    beforeEach(function () {
        Storage::fake('artwork');
        notificationResolver();
        artworkCache(true);
        $this->artwork = (string) app(ArtworkUrls::class)->url(SCDN_ARTWORK);
    });

    it('counts a miss then a hit', function () {
        Http::fake(['i.scdn.co/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg'])]);

        $this->get($this->artwork)->assertOk();
        $this->get($this->artwork)->assertOk();

        $this->metrics->assertIncremented('artwork_cache_total', ['result' => ArtworkCacheResult::Miss->value], 1);
        $this->metrics->assertIncremented('artwork_cache_total', ['result' => ArtworkCacheResult::Hit->value], 1);
    });

    it('counts a failed fetch as an error', function () {
        Http::fake(['i.scdn.co/*' => Http::response('nope', 500)]);

        $this->get($this->artwork)->assertRedirect();

        $this->metrics->assertIncremented('artwork_cache_total', ['result' => ArtworkCacheResult::Error->value], 1);
    });

    it('exposes the cached bytes as a gauge', function () {
        Cache::flush();
        Storage::disk('artwork')->put('ab/cd/file.jpg', 'ABCDE');
        Storage::disk('artwork')->put('ab/cd/other.png', '123');
        config(['prometheus.enabled' => true, 'app.version' => '9.9.9']);
        app()->forgetInstance(CollectorRegistry::class);
        app(PrometheusServiceProvider::class, ['app' => app()])->boot();
        Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');

        expect(ArtworkFetcher::cachedBytes())->toBe(8);
        $this->get('/metrics/app')->assertOk()->assertSee('musicparty_artwork_cache_bytes 8', false);

        app()->forgetInstance(CollectorRegistry::class);
        app(CollectorRegistry::class)->wipeStorage();
    });
});

describe('fallback tracks', function () {
    beforeEach(function () {
        Cache::flush();
        $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'weighted' => false]);
    });

    it('counts a Fallback Playlist track sent to the Player', function () {
        UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->create(['user_id' => null, 'queued_at' => null]);

        app(QueueSelector::class)->sendNext($this->party);

        $this->metrics->assertIncremented('fallback_tracks_sent_total', [], 1);
    });

    it('does not count a requested track', function () {
        UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->for(User::factory()->create())->create(['queued_at' => null]);

        app(QueueSelector::class)->sendNext($this->party);

        expect(UpcomingSong::query()->whereNotNull('queued_at')->count())->toBe(1);
        $this->metrics->assertNothingRecorded();
    });
});
