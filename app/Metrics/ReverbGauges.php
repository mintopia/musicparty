<?php

namespace App\Metrics;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Pusher\Pusher;
use Throwable;

final class ReverbGauges
{
    private const int CACHE_SECONDS = 15;

    private const int TIMEOUT_SECONDS = 2;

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

    /** A dedicated client: the broadcast one allows 30s, which would stall a scrape on a hung Reverb. */
    private static function pusher(): Pusher
    {
        /** @var array{key: string, secret: string, app_id: string, options?: array<string, mixed>, client_options?: array<string, mixed>} $config */
        $config = config('broadcasting.connections.reverb');

        return new Pusher(
            $config['key'],
            $config['secret'],
            $config['app_id'],
            ['timeout' => self::TIMEOUT_SECONDS] + ($config['options'] ?? []),
            new Client(['connect_timeout' => self::TIMEOUT_SECONDS, 'timeout' => self::TIMEOUT_SECONDS] + ($config['client_options'] ?? [])),
        );
    }

    /**
     * @return array{up: int, connections: int}
     */
    private static function snapshot(): array
    {
        try {
            $response = self::pusher()->get('/connections');
        } catch (Throwable) {
            return ['up' => 0, 'connections' => 0];
        }

        if (! is_object($response) || ! isset($response->connections) || ! is_int($response->connections)) {
            return ['up' => 0, 'connections' => 0];
        }

        return ['up' => 1, 'connections' => $response->connections];
    }
}
