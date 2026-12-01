<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Events\Party\PlayerCommand;
use App\Exceptions\DeviceNotFoundException;
use App\Exceptions\DeviceRestrictedException;
use App\Exceptions\NoActiveDeviceException;
use App\Exceptions\PartyRelinkRequiredException;
use App\Exceptions\PlaybackBusyException;
use App\Models\Party;
use App\Models\Song;
use App\Services\Contracts\MusicProvider;
use App\Services\Contracts\ProviderPlayback;
use App\Services\Music\Data\Device;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\MusicProviderFactory;
use App\Services\Playback\ContextPlaylist;
use App\Services\Playback\PartyDashboardCache;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PlaybackControl
{
    public const int PREVIOUS_RESTART_THRESHOLD_MS = 3000;

    public function __construct(
        protected MusicProviderFactory $providers,
        protected PlaybackSync $sync,
        protected QueueSelector $selector,
        protected ContextPlaylist $context,
        protected PlaybackStatus $status,
    ) {}

    public function perform(Party $party, string $action, ?string $deviceId = null, ?int $positionMs = null): void
    {
        try {
            $this->dispatchAction($party, $action, $deviceId, $positionMs);
        } finally {
            PartyDashboardCache::forget($party);
        }
    }

    protected function dispatchAction(Party $party, string $action, ?string $deviceId, ?int $positionMs): void
    {
        if ($action === 'previous') {
            $this->previous($party);

            return;
        }

        if ($action === 'play' && $party->hasFreshPushedPlayback()) {
            try {
                $this->performViaProvider($party, $action, $deviceId, $positionMs);
            } catch (NoActiveDeviceException $exception) {
                if (! $this->resumeOnPushedDevice($party, $action, $deviceId, $positionMs) && ! $this->sendToCurrentPlayer($party, $action, $deviceId, $positionMs)) {
                    throw $exception;
                }
            }

            return;
        }

        if ($this->sendToCurrentPlayer($party, $action, $deviceId, $positionMs)) {
            return;
        }

        $this->performViaProvider($party, $action, $deviceId, $positionMs);
    }

    /**
     * Encore and the Web Player are Connect devices. A bare pushed `play` can make Spotify re-read the emptied party context and skip the track, so the paused track is resumed by URI at its position on the Player's own device first.
     */
    protected function resumeOnPushedDevice(Party $party, string $action, ?string $deviceId, ?int $positionMs): bool
    {
        $pushedDeviceId = $this->pushedDeviceId($party);
        if ($deviceId !== null || $pushedDeviceId === null) {
            return false;
        }

        try {
            $this->performViaProvider($party, $action, $pushedDeviceId, $positionMs);
        } catch (NoActiveDeviceException|DeviceNotFoundException|DeviceRestrictedException $exception) {
            Log::debug("{$party}: Could not resume on the pushed Player device: {$exception->getMessage()}");

            return false;
        }

        return true;
    }

    protected function pushedDeviceId(Party $party): ?string
    {
        if ($party->playback_source === PlaybackSource::WebPlayer && $party->device_id !== null) {
            return $party->device_id;
        }

        return $this->status->recall($party)->deviceId ?? $party->recent_device_id;
    }

    protected function performViaProvider(Party $party, string $action, ?string $deviceId, ?int $positionMs): void
    {
        $provider = $this->providers->forParty($party, Purpose::Control);
        Log::debug("{$party}: Playback control -> {$action}()");

        match ($action) {
            'play' => $this->play($party, $provider, $deviceId),
            'pause' => $provider->pause(),
            'next' => $provider->next(),
            'seek' => $provider->seek($positionMs ?? throw new InvalidArgumentException('Seek requires a position.')),
            default => throw new InvalidArgumentException('Unsupported party control action.'),
        };
    }

    protected function sendToCurrentPlayer(Party $party, string $action, ?string $deviceId, ?int $positionMs): bool
    {
        $player = $party->playback_source;
        if ($player === null || ! $party->hasFreshPushedPlayback()) {
            return false;
        }

        // Device transfer is a Web API concept; pushed Players cannot honour it.
        if ($action === 'play' && $deviceId !== null) {
            return false;
        }

        $command = match ($action) {
            'play' => ['type' => 'play'],
            'pause' => ['type' => 'pause'],
            'next' => ['type' => 'next'],
            'seek' => $positionMs === null ? null : ['type' => 'seek', 'position_ms' => $positionMs],
            default => null,
        };
        if ($command === null) {
            return false;
        }

        Log::debug("{$party}: Playback control -> {$action}() via {$player->value}");
        try {
            PlayerCommand::dispatch($party, $player, $command);
        } catch (BroadcastException $exception) {
            Log::warning("{$party}: Could not send {$action}() to {$player->value}, using the provider instead: {$exception->getMessage()}");

            return false;
        }

        return true;
    }

    /**
     * Moves Spotify playback to the device through the Web API, keeping the play or pause state it has.
     * A pushed Player the party is leaving is dropped as the source, so the next state from the new device is accepted.
     */
    public function transfer(Party $party, string $deviceId): void
    {
        if ($this->providers->partyNeedsRelink($party)) {
            throw new PartyRelinkRequiredException;
        }

        $ran = $this->sync->withLock($party, function () use ($party, $deviceId): void {
            $provider = $this->providers->forParty($party, Purpose::Control);
            $device = $this->findDevice($provider->devices(), $deviceId);
            $provider->transferPlayback($deviceId);
            Log::info("{$party}: Transferred playback to {$device->name}");
            $this->recordTransfer($party, $device);
        });
        PartyDashboardCache::forget($party);
        if (! $ran) {
            throw new PlaybackBusyException;
        }
    }

    /**
     * @param  list<Device>  $devices
     */
    protected function findDevice(array $devices, string $deviceId): Device
    {
        foreach ($devices as $device) {
            if ($device->id === $deviceId) {
                return $device->isRestricted ? throw new DeviceRestrictedException : $device;
            }
        }

        throw new DeviceNotFoundException;
    }

    protected function recordTransfer(Party $party, Device $device): void
    {
        $remembered = $this->status->recall($party);
        $source = $party->playback_source;
        $playerDeviceId = $source === PlaybackSource::WebPlayer ? $party->device_id : ($remembered->deviceId ?? $party->recent_device_id);

        $party->recent_device_id = $device->id;
        if ($source?->isPushed() === true && $playerDeviceId !== $device->id) {
            $party->playback_source = PlaybackSource::Polling;
            $party->playback_received_at = now();
            $remembered = $remembered?->withSource(PlaybackSource::Polling);
        }
        $party->save();

        if ($remembered !== null) {
            $this->status->remember($party, $remembered->withDevice($device->id, $device->name));
        }
    }

    /**
     * @return list<Device>
     */
    public function devices(Party $party): array
    {
        return $this->providers->forParty($party, Purpose::Control)->devices();
    }

    public function deviceName(Party $party, string $deviceId): string
    {
        foreach ($this->devices($party) as $device) {
            if ($device->id === $deviceId) {
                return $device->name;
            }
        }

        return 'Unknown';
    }

    protected function play(Party $party, MusicProvider&ProviderPlayback $provider, ?string $deviceId): void
    {
        if ($deviceId !== null) {
            $provider->transferPlayback($deviceId);
        }
        $deviceId ??= $party->recent_device_id;
        $state = $provider->currentPlayback();
        if ($state?->trackId !== null) {
            if ($state->isPlaying) {
                $provider->play($deviceId);

                return;
            }
            $this->resume($party, $provider, $deviceId, $state->trackId, $state->progressMs);

            return;
        }

        $trackId = $party->song->provider_track_id
            ?? $party->history()->orderBy('played_at', 'desc')->first()?->song->provider_track_id;

        if ($trackId === null) {
            $this->sync->withLock($party, fn () => $this->selector->sendNext($party));
            $trackId = $party->upcoming()->orderBy('queued_at', 'desc')->first()?->song->provider_track_id;
        }

        $track = $trackId === null ? null : $this->sync->trackFor($party, $provider, $trackId);
        if ($track === null) {
            $provider->play($deviceId);

            return;
        }

        $paused = $this->status->recall($party);
        if ($paused !== null && $paused->trackId === $track->id && ! $paused->isPlaying) {
            $this->resume($party, $provider, $deviceId, $track->id, $paused->progressMs, $track);

            return;
        }

        $ran = $this->sync->withLock($party, fn () => $provider->playInContext($this->context->ensure($party, $provider), $track, $deviceId));
        if (! $ran) {
            throw new PlaybackBusyException;
        }
    }

    /**
     * The party context playlist is emptied after a track starts, so resuming through it (or a bare resume that re-reads it) makes Spotify move on to the next track.
     */
    protected function resume(Party $party, MusicProvider&ProviderPlayback $provider, ?string $deviceId, string $trackId, int $positionMs, ?Track $track = null): void
    {
        $track ??= $this->sync->trackFor($party, $provider, $trackId);
        $provider->play($deviceId, $track, $positionMs);
    }

    /**
     * Within the first seconds of a track Previous goes back to the party's previous track, otherwise it restarts the current one, whichever player is in use.
     */
    protected function previous(Party $party): void
    {
        $provider = $this->providers->forParty($party, Purpose::Control);
        $state = $party->hasFreshPushedPlayback() ? $this->status->recall($party) : $provider->currentPlayback();
        $previous = $this->previousPlayedSong($party);
        $track = $state === null || $previous === null || $this->positionOf($state) > self::PREVIOUS_RESTART_THRESHOLD_MS
            ? null
            : $this->sync->trackFor($party, $provider, $previous->provider_track_id);

        if ($track === null) {
            $this->dispatchAction($party, 'seek', null, 0);

            return;
        }

        Log::debug("{$party}: Playback control -> previous() to {$track->id}");
        $this->resume($party, $provider, $party->recent_device_id, $track->id, 0, $track);
    }

    protected function previousPlayedSong(Party $party): ?Song
    {
        return $party->history()
            ->when($party->song_id !== null, fn ($query) => $query->where('song_id', '!=', $party->song_id))
            ->orderBy('played_at', 'desc')
            ->first()?->song;
    }

    protected function positionOf(PlaybackState $state): int
    {
        $elapsed = $state->isPlaying ? max(0, (int) $state->sampledAt->diffInMilliseconds(now())) : 0;

        return $state->progressMs + $elapsed;
    }
}
