<?php

namespace App\Metrics;

use App\Enums\ArtworkCacheResult;
use App\Enums\FlagOutcome;
use App\Enums\Limiter;
use App\Enums\NotificationEvent;
use App\Enums\NotificationResult;
use App\Enums\RequestRefusalReason;

/** Counters for notifications, refusals, moderation, rate limits, artwork and fallback tracks; label values come from enums. */
final readonly class OperationalMetrics
{
    public function __construct(private MetricsRecorder $metrics) {}

    public function notificationDelivery(NotificationEvent $kind, NotificationResult $result): void
    {
        $this->metrics->increment(
            'notifications_sent_total',
            'Notification delivery attempts by event kind and result',
            ['kind' => $kind->value, 'result' => $result->value],
        );
    }

    public function requestRefused(RequestRefusalReason $reason): void
    {
        $this->metrics->increment(
            'requests_refused_total',
            'Submitted Requests refused by the Request rules or request limit, by reason',
            ['reason' => $reason->value],
        );
    }

    public function flaggedRequestResolved(FlagOutcome $decision): void
    {
        $this->metrics->increment(
            'flagged_requests_resolved_total',
            'Flagged Requests resolved by a moderator, by decision',
            ['decision' => $decision->value],
        );
    }

    public function rateLimitHit(Limiter $limiter): void
    {
        $this->metrics->increment(
            'rate_limit_hits_total',
            'Requests rejected by a rate limiter, by limiter',
            ['limiter' => $limiter->value],
        );
    }

    public function artworkCache(ArtworkCacheResult $result): void
    {
        $this->metrics->increment(
            'artwork_cache_total',
            'Artwork proxy lookups by cache result',
            ['result' => $result->value],
        );
    }

    public function fallbackTrackSent(): void
    {
        $this->metrics->increment(
            'fallback_tracks_sent_total',
            'Fallback Playlist tracks sent to the Player because the queue ran dry',
        );
    }
}
