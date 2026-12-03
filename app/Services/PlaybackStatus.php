<?php

namespace App\Services;

use App\Models\Party;
use App\Services\Music\Data\PlaybackState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class PlaybackStatus
{
    private const int TTL_SECONDS = 86400;

    public function remember(Party $party, PlaybackState $state): void
    {
        Cache::put($this->key($party), $state, self::TTL_SECONDS);
    }

    public function recall(Party $party): ?PlaybackState
    {
        $state = Cache::get($this->key($party));

        return $state instanceof PlaybackState ? $state : null;
    }

    public function markSynced(Party $party): void
    {
        Cache::put($this->syncedKey($party), now()->getTimestamp(), self::TTL_SECONDS);
    }

    public function lastSyncedAt(Party $party): ?CarbonImmutable
    {
        $timestamp = Cache::get($this->syncedKey($party));

        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestamp((int) $timestamp) : null;
    }

    public function forParty(Party $party): object
    {
        $state = $this->recall($party);

        if ($state === null) {
            $sampledAt = now()->toIso8601String();

            return (object) [
                'device' => null,
                'repeat' => null,
                'shuffle' => null,
                'active' => false,
                'isPlaying' => false,
                'progress' => null,
                'progressMs' => null,
                'length' => null,
                'updatedAt' => $sampledAt,
                'sampledAt' => $sampledAt,
            ];
        }

        $isCurrentSong = $party->song !== null && $state->trackId === $party->song->provider_track_id;

        return (object) [
            'device' => $state->deviceId === null && $state->deviceName === null ? null : (object) [
                'id' => $state->deviceId,
                'name' => $state->deviceName,
                'type' => null,
                'volume' => null,
            ],
            'repeat' => $state->repeat,
            'shuffle' => $state->shuffle,
            'active' => $isCurrentSong,
            'isPlaying' => $state->isPlaying,
            'progress' => $isCurrentSong ? $state->progressMs : null,
            'progressMs' => $isCurrentSong ? $state->progressMs : null,
            'length' => $isCurrentSong ? $party->song->length : null,
            'updatedAt' => $state->sampledAt->toIso8601String(),
            'sampledAt' => $state->sampledAt->toIso8601String(),
        ];
    }

    private function syncedKey(Party $party): string
    {
        return "party.{$party->id}.playback-synced";
    }

    private function key(Party $party): string
    {
        return "party.{$party->id}.playback";
    }
}
