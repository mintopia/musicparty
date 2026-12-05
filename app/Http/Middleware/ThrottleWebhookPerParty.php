<?php

namespace App\Http\Middleware;

use App\Enums\Limiter;
use App\Metrics\OperationalMetrics;
use App\Models\Party;
use App\Services\Music\Data\PlaybackSource;
use App\Services\PlayerReportMetrics;
use App\Support\LeakyBucket;
use App\Support\TuningSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThrottleWebhookPerParty
{
    public function handle(Request $request, Closure $next): Response
    {
        $party = $request->route('party');
        $partyKey = $party instanceof Party ? $party->getKey() : (string) $party;

        $bucket = new LeakyBucket(
            "webhook:{$partyKey}",
            TuningSetting::int(TuningSetting::WEBHOOK_BURST),
            TuningSetting::float(TuningSetting::WEBHOOK_LEAK_PER_SECOND),
        );

        if (! $bucket->attempt()) {
            app(PlayerReportMetrics::class)->record(PlaybackSource::Webhook, PlayerReportMetrics::THROTTLED);
            app(OperationalMetrics::class)->rateLimitHit(Limiter::Webhooks);

            return response('Too Many Requests', Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $next($request);
    }
}
