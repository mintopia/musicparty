<?php

namespace App\Support;

use App\Models\Setting;

final class TuningSetting
{
    public const string REQUEST_LOCK_WAIT_SECONDS = 'request-lock-wait-seconds';

    public const string WEBHOOK_BURST = 'webhook-burst';

    public const string WEBHOOK_LEAK_PER_SECOND = 'webhook-leak-per-second';

    public const string WEBHOOK_GLOBAL_PER_MINUTE = 'webhook-global-per-minute';

    public const string SEARCH_BURST = 'search-burst';

    public const string SEARCH_LEAK_PER_SECOND = 'search-leak-per-second';

    public const string SPOTIFY_TIMEOUT_SECONDS = 'spotify-timeout-seconds';

    public const string SPOTIFY_CONNECT_TIMEOUT_SECONDS = 'spotify-connect-timeout-seconds';

    public const string AI_REVIEW_RETENTION_DAYS = 'ai-review-retention-days';

    public const string METRICS_PARTY_ACTIVITY_HOURS = 'metrics-party-activity-hours';

    /** @var array<string, int|float> */
    public const array DEFAULTS = [
        self::REQUEST_LOCK_WAIT_SECONDS => 10,
        self::WEBHOOK_BURST => 20,
        self::WEBHOOK_LEAK_PER_SECOND => 5.0,
        self::WEBHOOK_GLOBAL_PER_MINUTE => 300,
        self::SEARCH_BURST => 10,
        self::SEARCH_LEAK_PER_SECOND => 1.0,
        self::SPOTIFY_TIMEOUT_SECONDS => 8,
        self::SPOTIFY_CONNECT_TIMEOUT_SECONDS => 4,
        self::AI_REVIEW_RETENTION_DAYS => 30,
        self::METRICS_PARTY_ACTIVITY_HOURS => 24,
    ];

    public static function int(string $code): int
    {
        return (int) Setting::fetch($code, self::DEFAULTS[$code]);
    }

    public static function float(string $code): float
    {
        return (float) Setting::fetch($code, self::DEFAULTS[$code]);
    }
}
