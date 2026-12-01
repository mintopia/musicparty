<?php

namespace App\Services\Music\Data;

use Carbon\CarbonImmutable;

final readonly class PlaybackState
{
    public function __construct(
        public bool $isPlaying,
        public ?string $trackId,
        public ?string $linkedFromId,
        public ?int $durationMs,
        public int $progressMs,
        public CarbonImmutable $sampledAt,
        public bool $shuffle,
        public string $repeat,
        public ?string $deviceId,
        public ?string $deviceName,
        public PlaybackSource $source,
        /** @var list<string>|null null when the player has not reported its queue */
        public ?array $upcomingTrackIds = null,
        public ?PlaybackConnectionStatus $connectionStatus = null,
        public ?string $contextUri = null,
    ) {}

    /**
     * Whether the device is playing or still holds a track (paused-but-active); an idle device with nothing loaded is not the player.
     */
    public function isActive(): bool
    {
        return $this->isPlaying || $this->trackId !== null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        foreach ($data as $property => $value) {
            $this->{$property} = $value;
        }
        if (! array_key_exists('upcomingTrackIds', $data)) {
            $this->upcomingTrackIds = null;
        }
    }

    public function withSource(PlaybackSource $source): self
    {
        return new self($this->isPlaying, $this->trackId, $this->linkedFromId, $this->durationMs, $this->progressMs, $this->sampledAt, $this->shuffle, $this->repeat, $this->deviceId, $this->deviceName, $source, $this->upcomingTrackIds, $this->connectionStatus, $this->contextUri);
    }

    public function withDevice(?string $deviceId, ?string $deviceName): self
    {
        return new self($this->isPlaying, $this->trackId, $this->linkedFromId, $this->durationMs, $this->progressMs, $this->sampledAt, $this->shuffle, $this->repeat, $deviceId, $deviceName, $this->source, $this->upcomingTrackIds, $this->connectionStatus, $this->contextUri);
    }

    public function differsOnlyInProgress(self $other): bool
    {
        return $this->withProgress($other->progressMs, $other->sampledAt) == $other;
    }

    public function withProgress(int $progressMs, CarbonImmutable $sampledAt): self
    {
        return new self($this->isPlaying, $this->trackId, $this->linkedFromId, $this->durationMs, $progressMs, $sampledAt, $this->shuffle, $this->repeat, $this->deviceId, $this->deviceName, $this->source, $this->upcomingTrackIds, $this->connectionStatus, $this->contextUri);
    }

    public static function idle(PlaybackSource $source): self
    {
        return new self(false, null, null, null, 0, CarbonImmutable::now(), false, 'off', null, null, $source);
    }
}
