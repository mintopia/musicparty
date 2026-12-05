<?php

namespace App\Mods\AiRequestReview;

use App\Enums\AiReviewOutcome;
use App\Metrics\MetricsRecorder;
use App\Models\AiReview;

class AiReviewMetrics
{
    public function __construct(private readonly MetricsRecorder $metrics, private readonly AiReviewWait $wait) {}

    public function record(AiReviewTrace $trace, AiReviewOutcome $outcome, float $latencyMs): void
    {
        $driver = $trace->driver;

        $this->metrics->increment('ai_reviews_total', 'AI reviews by driver, outcome and criterion', [
            'driver' => $driver,
            'outcome' => $outcome->value,
            'criterion' => $trace->criterion->value ?? 'none',
        ]);

        foreach (['prompt' => $trace->promptTokens, 'completion' => $trace->completionTokens] as $kind => $tokens) {
            if ($tokens !== null && $tokens > 0) {
                $this->metrics->increment('ai_review_tokens_total', 'AI review tokens by driver and kind', ['driver' => $driver, 'kind' => $kind], $tokens);
            }
        }

        if ($trace->errorReason !== null) {
            $this->metrics->increment('ai_review_errors_total', 'AI review errors by driver and reason', ['driver' => $driver, 'reason' => $trace->errorReason->value]);
        }

        if ($trace->skipReason === null) {
            $seconds = $latencyMs / 1000;
            $this->metrics->observe('ai_review_duration_seconds', 'Time spent waiting on an AI review', $seconds, ['driver' => $driver], [0.1, 0.25, 0.5, 1, 2.5, 5, 10, 20]);
            $this->wait->add($seconds);
        }
    }

    /**
     * Parties whose breaker is open now. The breaker opens on a failure, and every failure leaves an error review, so an open breaker implies one inside the open window.
     */
    public static function openBreakers(AiReviewBreaker $breaker): int
    {
        return AiReview::query()
            ->where('outcome', AiReviewOutcome::Error)
            ->where('created_at', '>=', now()->subSeconds(AiReviewBreaker::OPEN_SECONDS))
            ->distinct()
            ->pluck('party_id')
            ->filter(fn (int $partyId): bool => $breaker->isOpenFor($partyId))
            ->count();
    }
}
