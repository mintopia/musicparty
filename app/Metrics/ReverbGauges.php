<?php

namespace App\Metrics;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class ReverbGauges
{
    private const int CACHE_SECONDS = 15;

    private const string CACHE_KEY = 'metrics:reverb-gauges';

    /**
     * @return list<array{int, list<string>}>
     */
    public static function samples(string $metric): array
    {
        /** @var array<string, int> $snapshot */
        $snapshot = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => self::snapshot());

        return [[$snapshot[$metric] ?? 0, []]];
    }

    /**
     * @return array{up: int, connections: int}
     */
    private static function snapshot(): array
    {
        try {
            $broadcaster = Broadcast::connection('reverb');
            $response = $broadcaster instanceof PusherBroadcaster ? $broadcaster->getPusher()->get('/connections') : false;
        } catch (Throwable) {
            return ['up' => 0, 'connections' => 0];
        }

        if (! is_object($response) || ! isset($response->connections) || ! is_int($response->connections)) {
            return ['up' => 0, 'connections' => 0];
        }

        return ['up' => 1, 'connections' => $response->connections];
    }
}
