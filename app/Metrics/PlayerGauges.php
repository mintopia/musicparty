<?php

namespace App\Metrics;

use App\Models\Party;
use App\Services\Music\Data\PlaybackSource;
use App\Services\PlayerReportMetrics;
use Illuminate\Support\Facades\Cache;

final class PlayerGauges
{
    public const string NONE = 'none';

    private const int CACHE_SECONDS = 15;

    private const string CACHE_KEY = 'metrics:player-gauges';

    /**
     * @return list<array{int, list<string>}>
     */
    public static function samples(string $metric): array
    {
        /** @var array<string, list<array{int, list<string>}>> $snapshot */
        $snapshot = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => self::snapshot());

        return $snapshot[$metric] ?? [];
    }

    /**
     * @return array<string, list<array{int, list<string>}>>
     */
    private static function snapshot(): array
    {
        $codes = PartyGauges::activePartyCodes();
        $parties = Party::query()->whereIn('id', array_keys($codes))->get(['id', 'code', 'playback_source', 'playback_received_at']);

        $lastReport = [];
        $bySource = [self::NONE => 0];
        foreach (PlaybackSource::cases() as $source) {
            $bySource[PlayerReportMetrics::sourceLabel($source)] = 0;
        }

        foreach ($parties as $party) {
            $label = $party->playback_source === null ? self::NONE : PlayerReportMetrics::sourceLabel($party->playback_source);
            $bySource[$label]++;
            if ($party->playback_received_at !== null) {
                $lastReport[] = [$party->playback_received_at->getTimestamp(), [$party->code]];
            }
        }

        $byPlayer = [];
        foreach ($bySource as $label => $count) {
            $byPlayer[] = [$count, [$label]];
        }

        return ['last_report' => $lastReport, 'by_player' => $byPlayer];
    }
}
