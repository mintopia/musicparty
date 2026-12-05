<?php

use App\Enums\AiReviewErrorReason;
use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\User;
use App\Mods\AiRequestReview\AiRequestReviewMod;
use App\Mods\AiRequestReview\AiReviewBreaker;
use App\Mods\AiRequestReview\AiReviewMetrics;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Mods\AiRequestReview\RequestReviewAgent;
use App\Mods\PartyMods;
use App\Services\ModSettingsStore;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Requests\RequestRules;
use App\Support\Outbound\HostResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function metricsReviewSetup(string $driver): array
{
    Artisan::call('mods:sync');
    $party = Party::factory()->create(['provider_id' => 'fake', 'allow_requests' => true, 'explicit' => true, 'flag_requests' => true])->refresh();
    $member = PartyMember::factory()->for($party)->for(User::factory())->create();
    $store = app(ModSettingsStore::class);
    $store->set($party, AiRequestReviewMod::CODE, 'driver', $driver);
    $store->set($party, AiRequestReviewMod::CODE, 'endpoint', 'https://llm.example.test/v1');
    $store->set($party, AiRequestReviewMod::CODE, 'model', 'review-1');
    $store->set($party, AiRequestReviewMod::CODE, 'api_key', 'secret');
    app(PartyMods::class)->enable($party, AiRequestReviewMod::CODE);

    return [$party->refresh(), $member];
}

function metricsReview(Party $party, PartyMember $member, string $trackId = 'fake-track-1'): void
{
    $track = app(FakeMusicProvider::class)->getTrack($trackId) ?? throw new RuntimeException('No fake track');
    app(RequestRules::class)->check($party, $member, $track);
}

function metricsAnswer(float $score, array $usage = []): array
{
    return ['answers' => ['suitability' => ['type' => 'score', 'score' => $score, 'legend' => [0 => 'No', 4 => 'Yes'], 'probabilities' => [], 'confidence' => 0.9]], 'usage' => $usage];
}

beforeEach(function () {
    Http::preventStrayRequests();
    app()->instance(HostResolver::class, new class extends HostResolver
    {
        public function resolve(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
});

it('counts outcomes with driver and criterion, plus tokens and duration', function () {
    Http::fake(['*' => Http::response(metricsAnswer(4, ['prompt_tokens' => 300, 'completion_tokens' => 12, 'total_tokens' => 312]))]);
    [$party, $member] = metricsReviewSetup('decision-model');

    metricsReview($party, $member);

    $this->metrics->assertIncremented('ai_reviews_total', ['driver' => 'decision-model', 'outcome' => 'allow', 'criterion' => 'none'], 1);
    expect($this->metrics->incrementTotal('ai_review_tokens_total', ['driver' => 'decision-model', 'kind' => 'prompt']))->toBe(300)
        ->and($this->metrics->incrementTotal('ai_review_tokens_total', ['driver' => 'decision-model', 'kind' => 'completion']))->toBe(12);
    $this->metrics->assertObserved('ai_review_duration_seconds', ['driver' => 'decision-model']);
});

it('counts flag and reject outcomes', function (string $verdict, string $outcome) {
    RequestReviewAgent::fake([['verdict' => $verdict, 'reason' => 'Because', 'criterion' => 'offensive']]);
    [$party, $member] = metricsReviewSetup('openai-compatible');

    metricsReview($party, $member);

    $this->metrics->assertIncremented('ai_reviews_total', ['driver' => 'openai-compatible', 'outcome' => $outcome, 'criterion' => 'offensive'], 1);
})->with([['flag', 'flag'], ['reject', 'reject']]);

it('counts each error reason', function (Closure $response, AiReviewErrorReason $reason) {
    Http::fake(['*' => $response]);
    [$party, $member] = metricsReviewSetup('decision-model');

    metricsReview($party, $member);

    $this->metrics->assertIncremented('ai_review_errors_total', ['driver' => 'decision-model', 'reason' => $reason->value], 1);
    $this->metrics->assertIncremented('ai_reviews_total', ['driver' => 'decision-model', 'outcome' => 'error', 'criterion' => 'none'], 1);
})->with([
    'timeout' => [fn () => fn () => throw new ConnectionException('timed out'), AiReviewErrorReason::Timeout],
    'http error' => [fn () => Http::response('boom', 500), AiReviewErrorReason::HttpError],
    'malformed' => [fn () => Http::response(['answers' => []]), AiReviewErrorReason::Malformed],
]);

it('counts an unsafe endpoint', function () {
    Http::fake();
    [$party, $member] = metricsReviewSetup('decision-model');
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'decision_endpoint', 'http://127.0.0.1/v1');

    metricsReview($party, $member);

    $this->metrics->assertIncremented('ai_review_errors_total', ['driver' => 'decision-model', 'reason' => 'unsafe_endpoint'], 1);
});

it('counts an open breaker as a skipped review without duration', function () {
    Http::fake(['*' => Http::response('boom', 500)]);
    [$party, $member] = metricsReviewSetup('decision-model');
    foreach (range(1, AiReviewBreaker::FAILURE_THRESHOLD) as $i) {
        metricsReview($party, $member, 'fake-track-'.$i);
    }
    $waitBefore = app(AiReviewWait::class)->seconds();

    metricsReview($party, $member, 'fake-track-9');

    $this->metrics->assertIncremented('ai_review_errors_total', ['driver' => 'decision-model', 'reason' => 'breaker_open'], 1);
    $this->metrics->assertIncremented('ai_reviews_total', ['driver' => 'decision-model', 'outcome' => 'skipped', 'criterion' => 'none'], 1);
    expect(app(AiReviewWait::class)->seconds())->toBe($waitBefore);
});

it('reports the open breakers count', function () {
    Http::fake(['*' => Http::response('boom', 500)]);
    [$party, $member] = metricsReviewSetup('decision-model');
    expect(AiReviewMetrics::openBreakers(app(AiReviewBreaker::class)))->toBe(0);

    foreach (range(1, AiReviewBreaker::FAILURE_THRESHOLD) as $i) {
        metricsReview($party, $member, 'fake-track-'.$i);
    }

    expect(AiReviewMetrics::openBreakers(app(AiReviewBreaker::class)))->toBe(1);

    $this->travel(AiReviewBreaker::OPEN_SECONDS + 1)->seconds();
    Cache::flush();

    expect(AiReviewMetrics::openBreakers(app(AiReviewBreaker::class)))->toBe(0);
});

it('accumulates AI wait within a request and resets on the next', function () {
    Http::fake(['*' => Http::response(metricsAnswer(4))]);
    [$party, $member] = metricsReviewSetup('decision-model');

    metricsReview($party, $member, 'fake-track-1');
    metricsReview($party, $member, 'fake-track-2');
    $wait = app(AiReviewWait::class);

    expect($wait->seconds())->toBeGreaterThan(0.0);

    app()->forgetScopedInstances();

    expect(app(AiReviewWait::class))->not->toBe($wait)
        ->and(app(AiReviewWait::class)->seconds())->toBe(0.0);
});
