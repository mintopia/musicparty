<?php

namespace App\Metrics;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class UserGauges
{
    private const int CACHE_SECONDS = 15;

    /**
     * @return list<array{int, list<string>}>
     */
    public static function samples(): array
    {
        /** @var array{total: int, signed_in_24h: int, suspended: int} $counts */
        $counts = Cache::remember('metrics:user-gauges', self::CACHE_SECONDS, fn (): array => [
            'total' => User::query()->count(),
            'signed_in_24h' => User::query()->where('last_login', '>=', now()->subDay())->count(),
            'suspended' => User::query()->where('suspended', true)->count(),
        ]);

        return array_map(
            fn (string $state): array => [$counts[$state], [$state]],
            ['total', 'signed_in_24h', 'suspended'],
        );
    }
}
