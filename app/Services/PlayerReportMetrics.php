<?php

namespace App\Services;

use App\Metrics\MetricsRecorder;
use App\Services\Music\Data\PlaybackSource;

class PlayerReportMetrics
{
    public const string APPLIED = 'applied';

    public const string HEARTBEAT = 'heartbeat';

    public const string STALE = 'stale';

    public const string THROTTLED = 'throttled';

    public const string LOCK_LOST = 'lock_lost';

    public const string FAILED = 'failed';

    private const array BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10, 15];

    public function __construct(private readonly MetricsRecorder $metrics) {}

    public static function sourceLabel(PlaybackSource $source): string
    {
        return match ($source) {
            PlaybackSource::Webhook => 'playback_webhook',
            PlaybackSource::WebPlayer => 'web_player',
            PlaybackSource::Encore => 'encore',
            PlaybackSource::Polling => 'polling',
        };
    }

    public function record(PlaybackSource $source, string $outcome): void
    {
        $this->metrics->increment(
            'player_reports_total',
            'Player reports by source and outcome',
            ['source' => self::sourceLabel($source), 'outcome' => $outcome],
        );
    }

    public function observeApply(PlaybackSource $source, float $seconds): void
    {
        $this->metrics->observe(
            'player_report_apply_seconds',
            'Time spent applying a player report while holding the Party sync lock, by source',
            $seconds,
            ['source' => self::sourceLabel($source)],
            self::BUCKETS,
        );
    }

    /**
     * Runs the callback, observing its duration and recording the outcome it returns; an exception records a failure.
     *
     * @param  callable(): string  $callback
     */
    public function measure(PlaybackSource $source, callable $callback): void
    {
        $started = hrtime(true);
        try {
            $outcome = $callback();
        } catch (\Throwable $e) {
            $this->observeApply($source, (hrtime(true) - $started) / 1e9);
            $this->record($source, self::FAILED);

            throw $e;
        }
        $this->observeApply($source, (hrtime(true) - $started) / 1e9);
        $this->record($source, $outcome);
    }
}
