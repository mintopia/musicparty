<?php

namespace App\Mods\AiRequestReview;

use App\Enums\AiReviewCriterion;
use App\Enums\AiReviewErrorReason;
use App\Models\Party;
use App\Mods\PartyMods;
use App\Services\ModSettingsStore;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\Track;
use App\Services\Requests\RequestContext;
use App\Services\Requests\RequestDecision;
use App\Services\Requests\RequestMode;
use App\Services\Requests\RequestRule;
use App\Support\Outbound\EndpointGuard;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Ai;
use Throwable;

class AiRequestReviewRule implements RequestRule
{
    public const DRIVER_OPENAI_COMPATIBLE = 'openai-compatible';

    public const DRIVER_DECISION_MODEL = 'decision-model';

    public const MAX_TIMEOUT_SECONDS = 20;

    public const VERDICT_TTL_SECONDS = 300;

    public function __construct(protected ModSettingsStore $settings, protected PartyMods $partyMods, protected DecisionModelReviewer $decisionModel, protected AiReviewLog $log, protected PartyVibeSummary $vibe, protected PartyQueueSummary $queue, protected AiReviewRecorder $recorder, protected EndpointGuard $guard, protected AiReviewBreaker $breaker) {}

    public function decide(RequestContext $context, Track $track): RequestDecision
    {
        if ($context->mode !== RequestMode::Submit || ! $this->partyMods->isEnabled($context->party, AiRequestReviewMod::CODE)) {
            return RequestDecision::allow();
        }

        $driver = $this->setting($context->party, 'driver');
        $driver = is_string($driver) && $driver !== '' ? $driver : self::DRIVER_DECISION_MODEL;
        $log = [
            'party_id' => $context->party->id,
            'party_code' => $context->party->code,
            'track_provider' => $track->providerId,
            'track_id' => $track->id,
            'driver' => $driver,
        ];
        $startedAt = hrtime(true);
        $trace = new AiReviewTrace($context->party, $context->member, $track, $driver, $this->apiKeyOf($context->party));
        $this->log->debug('ai-review.start', $log);

        $cached = Cache::get($this->verdictKey($context, $track));
        if ($cached instanceof CachedVerdict) {
            $trace->skipReason = "Reused a cached verdict ({$cached->decision->outcome->value})";
            $trace->sourceReviewId = $cached->reviewId;

            return $this->logged($cached->decision, $log, $startedAt, 'cached_verdict', $trace);
        }
        if ($this->breaker->isOpen($context->party)) {
            Log::warning('AI Request Review skipped: circuit breaker open');
            $trace->skipReason = 'Skipped: the circuit breaker is open after repeated failures';
            $trace->errorReason = AiReviewErrorReason::BreakerOpen;

            return $this->logged(RequestDecision::allow(), $log, $startedAt, 'circuit_open', $trace);
        }

        if ($driver === self::DRIVER_DECISION_MODEL) {
            return $this->decideWithDecisionModel($context, $track, $log, $startedAt, $trace);
        }

        $model = $this->setting($context->party, 'model');
        if (! is_string($model) || $model === '') {
            return $this->logged(RequestDecision::allow(), $log, $startedAt, 'not_configured');
        }

        try {
            $guidelines = $this->settings->value($context->party, AiRequestReviewMod::CODE, 'guidelines');
            $guidelines = is_string($guidelines) ? $guidelines : null;
            $timeout = $this->timeout($context->party);
            $endpoint = $this->setting($context->party, 'endpoint');
            $addresses = is_string($endpoint) && $endpoint !== '' ? $this->guard->assertSafe($endpoint, $this->allowsInternalEndpoints()) : [];
            $options = $this->guard->pinnedOptions(is_string($endpoint) && $endpoint !== '' ? $endpoint : 'https://api.openai.com', $addresses);
            $provider = $this->providerName($context->party, $options);
            $partyData = $this->partyData($context, $track);
            $log += ['provider' => $provider, 'model' => $model, 'timeout' => $timeout, 'party_context_included' => $partyData !== null];
            $trace->model = $model;
            $trace->endpointHost = is_string($endpoint) ? (parse_url($endpoint, PHP_URL_HOST) ?: null) : null;
            [$verdict, $reason, $criterion] = $this->prompt($track, $guidelines, $provider, $model, $timeout, $partyData, $log, $trace);

            $decision = $this->logged($this->interpret($verdict, $reason, $criterion), $log, $startedAt, is_string($verdict) ? "verdict:{$verdict}" : 'no_verdict', $trace);

            return $this->succeeded($context, $track, $decision, $trace);
        } catch (Throwable $e) {
            Log::warning("AI Request Review unavailable: {$e->getMessage()}");

            return $this->failedOpen($e, $log, $startedAt, $trace, $context->party);
        }
    }

    protected function succeeded(RequestContext $context, Track $track, RequestDecision $decision, AiReviewTrace $trace): RequestDecision
    {
        $this->breaker->recordSuccess($context->party);
        Cache::put($this->verdictKey($context, $track), new CachedVerdict($decision, $trace->reviewId), self::VERDICT_TTL_SECONDS);

        return $decision;
    }

    protected function verdictKey(RequestContext $context, Track $track): string
    {
        return "ai-review.verdict.{$context->party->id}.{$context->member->id}.{$this->settingsHash($context->party)}.{$track->providerId}.{$track->id}";
    }

    protected function settingsHash(Party $party): string
    {
        $values = [];
        foreach (['driver', 'endpoint', 'api_key', 'model', 'decision_endpoint', 'decision_model', 'confidence_percentage', 'include_party_context', 'timeout', 'guidelines'] as $code) {
            $values[$code] = $this->setting($party, $code);
        }
        $values['allow_internal_endpoints'] = $this->allowsInternalEndpoints();

        return substr(hash('sha256', serialize($values)), 0, 16);
    }

    protected function timeout(Party $party): int
    {
        return min(self::MAX_TIMEOUT_SECONDS, max(1, (int) ($this->setting($party, 'timeout') ?? 10)));
    }

    protected function allowsInternalEndpoints(): bool
    {
        return $this->settings->instanceValue(AiRequestReviewMod::CODE, 'allow_internal_endpoints') === true;
    }

    /**
     * @param  array<string, mixed>  $log
     */
    protected function logged(RequestDecision $decision, array $log, int $startedAt, string $why, ?AiReviewTrace $trace = null): RequestDecision
    {
        $latency = $this->log->elapsedMs($startedAt);
        $this->log->debug('ai-review.outcome', $log + [
            'outcome' => $decision->outcome->value,
            'reason' => $decision->reason,
            'why' => $why,
            'latency_ms' => $latency,
        ]);
        if ($trace !== null) {
            $trace->reviewId = $this->recorder->record($trace, $decision, $latency)?->id;
        }

        return $decision;
    }

    /**
     * @param  array<string, mixed>  $log
     */
    protected function failedOpen(Throwable $e, array $log, int $startedAt, AiReviewTrace $trace, Party $party): RequestDecision
    {
        $this->breaker->recordFailure($party);
        $this->log->failure($e, $trace->secret, $log + ['latency_ms' => $this->log->elapsedMs($startedAt)]);
        $trace->errorClass = $e::class;
        $trace->errorReason = AiReviewErrorReason::fromThrowable($e);
        $trace->errorMessage = $this->log->redact($e->getMessage(), $trace->secret);

        return $this->logged(RequestDecision::allow(), $log, $startedAt, 'fail_open_on_error', $trace);
    }

    protected function apiKeyOf(Party $party): ?string
    {
        $apiKey = $this->setting($party, 'api_key');

        return is_string($apiKey) ? $apiKey : null;
    }

    /**
     * @param  array<string, mixed>  $log
     */
    protected function decideWithDecisionModel(RequestContext $context, Track $track, array $log, int $startedAt, AiReviewTrace $trace): RequestDecision
    {
        $party = $context->party;
        $apiKey = $this->setting($party, 'api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            return $this->logged(RequestDecision::allow(), $log, $startedAt, 'not_configured');
        }

        try {
            $guidelines = $this->setting($party, 'guidelines');
            $endpoint = $this->setting($party, 'decision_endpoint');
            $model = $this->setting($party, 'decision_model');
            $percentage = $this->setting($party, 'confidence_percentage');

            $stateWithQueue = $this->partyData($context, $track);
            $log['party_context_included'] = $this->partyState($party) !== null;
            $decision = $this->decisionModel->review(
                is_string($endpoint) && $endpoint !== '' ? $endpoint : DecisionModelReviewer::OPENROUTER_ENDPOINT,
                $apiKey,
                is_string($model) && $model !== '' ? $model : DecisionModelReviewer::DEFAULT_MODEL,
                is_string($guidelines) ? $guidelines : null,
                ['request' => $this->trackDetails($track)] + ($stateWithQueue !== null ? ['party' => $stateWithQueue] : []),
                $this->timeout($party),
                (is_numeric($percentage) ? (float) $percentage : DecisionModelReviewer::DEFAULT_CONFIDENCE_PERCENTAGE) / 100,
                $log,
                $trace,
                $this->allowsInternalEndpoints(),
            );

            return $this->succeeded($context, $track, $this->logged($decision, $log, $startedAt, 'decision_model', $trace), $trace);
        } catch (Throwable $e) {
            Log::warning('AI Request Review unavailable: '.(($e instanceof DecisionModelException || $e instanceof UnsafeEndpointException) ? $e->getMessage() : $e::class));

            return $this->failedOpen($e, $log, $startedAt, $trace, $party);
        }
    }

    /**
     * @param  array<string, mixed>|null  $partyData
     * @param  array<string, mixed>  $log
     * @return array{0: mixed, 1: mixed, 2: ?AiReviewCriterion}
     */
    protected function prompt(Track $track, ?string $guidelines, string $provider, string $model, int $timeout, ?array $partyData, array $log, AiReviewTrace $trace): array
    {
        $agent = new RequestReviewAgent($guidelines);
        $message = $this->describe($track, $partyData);
        $system = (string) $agent->instructions();
        $this->log->debug('ai-review.request', $log + ['system' => $system, 'user' => $message]);
        $trace->request = ['model' => $model, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $message]]];
        $startedAt = hrtime(true);

        $response = $agent->prompt($message, provider: $provider, model: $model, timeout: $timeout);

        $this->log->debug('ai-review.response', $log + [
            'latency_ms' => $this->log->elapsedMs($startedAt),
            'verdict' => $response['verdict'] ?? null,
            'reason' => $response['reason'] ?? null,
            'criterion' => $response['criterion'] ?? null,
        ]);
        $trace->response = ['verdict' => $response['verdict'] ?? null, 'reason' => $response['reason'] ?? null, 'criterion' => $response['criterion'] ?? null];
        $criterion = is_string($response['criterion'] ?? null) ? AiReviewCriterion::tryFrom($response['criterion']) : null;
        $trace->criterion = $criterion;
        if ($response->usage->totalTokens() > 0) {
            $trace->usage($response->usage->inputTokens, $response->usage->outputTokens, $response->usage->totalTokens());
        }

        return [$response['verdict'] ?? null, $response['reason'] ?? null, $criterion];
    }

    protected function interpret(mixed $verdict, mixed $reason, ?AiReviewCriterion $criterion = null): RequestDecision
    {
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
        $failed = $criterion !== AiReviewCriterion::None ? $criterion : null;

        return match ($verdict) {
            'reject' => RequestDecision::reject(AiReviewCriterion::prefixReason($failed, $reason ?? 'This song was rejected by the AI review')),
            'flag' => RequestDecision::flag(AiReviewCriterion::prefixReason($failed, $reason ?? 'Flagged by the AI review')),
            default => RequestDecision::allow(),
        };
    }

    /**
     * @param  array<string, mixed>  $httpOptions
     */
    protected function providerName(Party $party, array $httpOptions): string
    {
        $config = ['driver' => PinnedOpenAiCompatibleProvider::DRIVER, 'key' => $this->setting($party, 'api_key'), 'http_options' => $httpOptions];
        $endpoint = $this->setting($party, 'endpoint');
        if (is_string($endpoint) && $endpoint !== '') {
            $config['url'] = $endpoint;
        }

        return Ai::build($config)->name();
    }

    protected function setting(Party $party, string $code): mixed
    {
        return $this->settings->value($party, AiRequestReviewMod::CODE, $code);
    }

    /**
     * @param  array<string, mixed>|null  $partyData
     */
    protected function describe(Track $track, ?array $partyData = null): string
    {
        return json_encode(['request' => $this->trackDetails($track)] + ($partyData !== null ? ['party' => $partyData] : []), JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function partyData(RequestContext $context, Track $track): ?array
    {
        $partyState = $this->partyState($context->party);
        if (! $this->includesPartyContext($context->party)) {
            return $partyState;
        }

        return ($partyState ?? []) + $this->queue->forReview($context, $track);
    }

    protected function includesPartyContext(Party $party): bool
    {
        $include = $this->setting($party, 'include_party_context');

        return ! ($include === false || $include === '0' || $include === 0);
    }

    protected function partyContext(Party $party): ?string
    {
        if (! $this->includesPartyContext($party)) {
            return null;
        }
        $text = $this->vibe->text($party);

        return $text === '' ? null : $text;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function partyState(Party $party): ?array
    {
        if ($this->partyContext($party) === null) {
            return null;
        }
        $data = $this->vibe->data($party);

        return [
            'stats' => $data['stats'],
            'recent' => $data['recent'],
            'top_rated' => $data['top_rated'],
            'downvoted' => $data['downvoted'],
            'most_upvoted_requests' => $data['most_upvoted_requests'],
            'most_downvoted_requests' => $data['most_downvoted_requests'],
            'artists' => $data['artists'],
        ];
    }

    /**
     * @return array{title: string, artists: string, album: string, explicit: bool}
     */
    protected function trackDetails(Track $track): array
    {
        return [
            'title' => $track->name,
            'artists' => implode(', ', array_map(fn (ArtistRef $artist): string => $artist->name, $track->artists)),
            'album' => $track->album->name,
            'explicit' => $track->explicit,
        ];
    }
}
