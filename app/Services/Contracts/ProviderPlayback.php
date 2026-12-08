<?php

namespace App\Services\Contracts;

use App\Services\Music\Data\Device;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;

interface ProviderPlayback
{
    public function currentPlayback(): ?PlaybackState;

    public function sendToPlayer(Track $track): void;

    /**
     * How many tracks are queued to play after the current one, excluding any padding the provider adds to its queue:
     * copies of the current track and of the $playedTrackIds the party already played. Negative when nothing is playing.
     *
     * @param  list<string>  $playedTrackIds
     */
    public function queueDepth(array $playedTrackIds = []): int;

    /**
     * Whether the track is waiting in the provider's queue, to tell if a send that failed ambiguously took effect; the playing track never counts.
     */
    public function isTrackQueued(string $trackId): bool;

    /**
     * The playing track and the tracks queued behind it, or null when nothing is playing and the queue cannot be trusted.
     *
     * @return list<string>|null
     */
    public function heldTrackIds(): ?array;

    public function transferPlayback(string $deviceId): void;

    public function play(?string $deviceId = null, ?Track $track = null, int $positionMs = 0): void;

    /**
     * Starts $track from $positionMs on $deviceId (null = active device) with the given provider playlist as the playback context.
     */
    public function playInContext(string $playlistId, Track $track, ?string $deviceId = null, int $positionMs = 0): void;

    public function pause(): void;

    public function next(): void;

    public function seek(int $positionMs): void;

    /**
     * @return list<Device>
     */
    public function devices(): array;
}
