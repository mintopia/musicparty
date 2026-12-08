<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Events\Party\UpdatedEvent;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Services\Contracts\MusicProvider;
use App\Services\Contracts\ProviderPlayback;
use App\Services\Music\Data\PlaybackConnectionStatus;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\MusicProviderFactory;
use App\Services\Playback\ContextPlaylist;
use App\Services\Playback\PartyDashboardCache;
use App\Services\Queue\QueueCheckReason;
use Carbon\CarbonInterface;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PlaybackSync
{
    public const int LOCK_SECONDS = 15;

    public const int PUSHED_WAIT_SECONDS = 15;

    private const int RECEIVED_ORDER_SECONDS = 300;

    private const int UNKNOWN_TRACK_SECONDS = 600;

    private const int POLLING_FRESH_SECONDS = 120;

    private const int SEEK_THRESHOLD_MS = 3000;

    private const int PROGRESS_SELECT_SECONDS = 5;

    private bool $seekDetected = false;

    private ?Lock $heldLock = null;

    public function __construct(
        protected MusicProviderFactory $providers,
        protected QueueSelector $selector,
        protected PlaybackStatus $status,
        protected PlayerReportMetrics $reportMetrics,
    ) {}

    /**
     * Polls the Music Provider for the Party's playback and applies it; a forced sync ignores the pushed-player and debounce guards. Returns false when another sync holds the lock.
     */
    public function sync(Party $party, PlaybackSource $source = PlaybackSource::Polling, bool $force = false): bool
    {
        $locked = $this->withLock($party, fn () => $this->reportMetrics->measure($source, function () use ($party, $source, $force): string {
            Log::info("{$party}: Updating state");
            if (! $force && $party->hasFreshPushedPlayback()) {
                Log::debug("{$party}: Pushed playback state is fresh, not polling");

                return PlayerReportMetrics::STALE;
            }
            if (! $force && $party->poll && $party->updatedWithinDebounce()) {
                Log::debug("{$party}: Already updated state recently");

                return PlayerReportMetrics::THROTTLED;
            }

            $progressOnly = false;
            try {
                if ($this->providers->partyNeedsRelink($party)) {
                    Log::debug("{$party}: Provider needs re-linking, skipping update");

                    return PlayerReportMetrics::FAILED;
                }

                $provider = $this->providers->forParty($party, Purpose::Control);
                $this->refreshLock();
                $playback = $this->forcePlayback($party, $provider, $provider->currentPlayback());
                $this->refreshLock();
                $progressOnly = $this->applyState($party, $provider, $playback?->withSource($source) ?? PlaybackState::idle($source), $force);
            } finally {
                Cache::put($party->debounceKey(), true, Party::UPDATE_DEBOUNCE_SECONDS);
                if (! $progressOnly) {
                    $this->touchLastUpdated($party);
                }
            }

            return $progressOnly ? PlayerReportMetrics::HEARTBEAT : PlayerReportMetrics::APPLIED;
        }));
        if (! $locked) {
            $this->reportMetrics->record($source, PlayerReportMetrics::LOCK_LOST);
        }

        return $locked;
    }

    /**
     * Single entry point for a known playback state: updates the current track, records the Played Track, tops up the Queue and broadcasts.
     * Waits for the per-Party lock and resolves the state inside it, so a pushed frame merges onto the state applied before it.
     * A frame received before the last applied one is skipped. Encore is authoritative, so its frames are not ordered by sampledAt; other sources drop states sampled before the last applied one.
     * Returns false when the lock could not be acquired in time.
     *
     * @param  PlaybackState|callable(): ?PlaybackState  $state
     * @param  PlaybackSource|null  $reportedSource  labels the player report metrics; required for a lazily mapped state
     */
    public function apply(Party $party, PlaybackState|callable $state, ?int $receivedAtMs = null, ?PlaybackSource $reportedSource = null): bool
    {
        $reportedSource ??= $state instanceof PlaybackState ? $state->source : PlaybackSource::Polling;
        $locked = $this->withLock($party, fn () => $this->reportMetrics->measure($reportedSource, function () use ($party, $state, $receivedAtMs): string {
            $party->refresh();
            $receivedKey = "party-pushed-received:{$party->id}";
            $lastReceivedMs = Cache::get($receivedKey);
            $lastReceivedMs = is_numeric($lastReceivedMs) ? (int) $lastReceivedMs : null;
            if ($receivedAtMs !== null && $lastReceivedMs !== null && $receivedAtMs < $lastReceivedMs) {
                Log::debug("{$party}: Dropping pushed frame received before the last applied one");

                return PlayerReportMetrics::STALE;
            }

            $state = is_callable($state) ? $state() : $state;
            if ($state === null) {
                return PlayerReportMetrics::FAILED;
            }
            if ($state->source === PlaybackSource::Encore && ! $state->isActive() && ! $party->isEncoreActive()) {
                Log::debug("{$party}: Dropping inactive Encore state, Encore is not the active player");

                return PlayerReportMetrics::STALE;
            }
            if ($this->isStaleOrdered($party, $state)) {
                Log::debug("{$party}: Dropping stale-ordered playback state from {$state->source->value}");

                return PlayerReportMetrics::STALE;
            }

            $progressOnly = $this->applyState($party, $this->providers->forParty($party, Purpose::Control), $state);
            if ($receivedAtMs !== null) {
                Cache::put($receivedKey, $receivedAtMs, self::RECEIVED_ORDER_SECONDS);
            }

            return $progressOnly ? PlayerReportMetrics::HEARTBEAT : PlayerReportMetrics::APPLIED;
        }), self::PUSHED_WAIT_SECONDS);
        if (! $locked) {
            $this->reportMetrics->record($reportedSource, PlayerReportMetrics::LOCK_LOST);
        }

        return $locked;
    }

    /**
     * Runs the callback under the per-Party sync lock, broadcasting once if the rendered state changed.
     * Returns false when another caller holds the lock, after waiting up to $waitSeconds for it.
     *
     * @param  callable(): mixed  $callback
     */
    public function withLock(Party $party, callable $callback, int $waitSeconds = 0): bool
    {
        if (! config('musicparty.prevent_overlapping_updates')) {
            $this->coalescingBroadcasts($party, $callback);

            return true;
        }

        $lock = Cache::lock("party-sync:{$party->id}", self::LOCK_SECONDS);
        try {
            $acquired = $waitSeconds > 0 ? $lock->block($waitSeconds) : $lock->get();
        } catch (LockTimeoutException) {
            $acquired = false;
        }
        if (! $acquired) {
            Log::debug("{$party}: Sync already running, skipping");

            return false;
        }

        $outer = $this->heldLock;
        $this->heldLock = $lock instanceof Lock ? $lock : null;
        try {
            $this->coalescingBroadcasts($party, $callback);
        } finally {
            $this->heldLock = $outer;
            $lock->release();
        }

        return true;
    }

    /**
     * Extends the held sync lock's TTL. The lock is owner-aware, so a lock that expired and was taken by another caller is not touched.
     */
    public function refreshLock(): bool
    {
        return $this->heldLock?->refresh(self::LOCK_SECONDS) ?? false;
    }

    /**
     * Clocks from different sources are not comparable, so a frame from another source is judged by whether it is playing, not by its timestamp.
     */
    protected function isStaleOrdered(Party $party, PlaybackState $state): bool
    {
        $current = $party->playback_source;
        if ($current !== null && $current !== $state->source && $party->hasFreshPushedPlayback()) {
            if (! $state->isPlaying) {
                return true;
            }

            return false;
        } elseif ($state->source->isPushed() && $current !== null && $current !== $state->source && ! $state->isPlaying) {
            return $party->recent_device_id !== null && $state->deviceId !== $party->recent_device_id;
        } elseif ($state->source === PlaybackSource::Encore || $current !== $state->source) {
            return false;
        }

        return $this->orderingStamp($party)?->greaterThan($state->sampledAt) === true;
    }

    protected function orderingStamp(Party $party): ?CarbonInterface
    {
        $persisted = $party->playback_sampled_at;
        $recalled = $this->status->recall($party)?->sampledAt;

        return match (true) {
            $persisted === null => $recalled,
            $recalled === null => $persisted,
            default => $recalled->greaterThan($persisted) ? $recalled : $persisted,
        };
    }

    protected function deviatesFromExtrapolation(?PlaybackState $previous, PlaybackState $state): bool
    {
        if ($previous === null) {
            return false;
        }
        $elapsedMs = $previous->isPlaying ? max(0, $previous->sampledAt->diffInMilliseconds($state->sampledAt, false)) : 0;

        return abs($state->progressMs - ($previous->progressMs + $elapsedMs)) > self::SEEK_THRESHOLD_MS;
    }

    public function nextUpdateDelay(Party $party): ?int
    {
        if (! $party->poll) {
            return null;
        }

        $state = $this->status->recall($party);
        if (! $party->song || $state === null || ! $state->isPlaying) {
            return 60;
        }

        $remaining = ($party->song->length - $state->progressMs) / 1000;
        if ($remaining > 60) {
            return 60;
        }

        return max(5, (int) floor($remaining / 2));
    }

    public function trackFor(Party $party, MusicProvider $provider, string $trackId): ?Track
    {
        $song = Song::where(['provider_id' => $party->provider_id, 'provider_track_id' => $trackId])->first();

        return $song?->toTrack() ?? $provider->getTrack($trackId);
    }

    /**
     * @param  callable(): mixed  $sync
     */
    protected function coalescingBroadcasts(Party $party, callable $sync): void
    {
        $party->suppressRenderedBroadcasts(true);
        $this->seekDetected = false;
        $stateBefore = $this->renderedStateFingerprint($party);

        try {
            $sync();
        } finally {
            $party->suppressRenderedBroadcasts(false);
            if ($this->consumeSeek() || $this->renderedStateFingerprint($party) !== $stateBefore) {
                UpdatedEvent::dispatch($party);
            }
        }
    }

    protected function consumeSeek(): bool
    {
        $seeked = $this->seekDetected;
        $this->seekDetected = false;

        return $seeked;
    }

    protected function renderedStateFingerprint(Party $party): string
    {
        $state = (array) $party->getState();
        unset($state['updated_at']);
        $status = (array) $state['status'];
        unset($status['updatedAt'], $status['sampledAt'], $status['progress'], $status['progressMs']);
        $state['status'] = $status;

        return json_encode($state, JSON_THROW_ON_ERROR);
    }

    /**
     * Returns true when only progress changed, in which case nothing is persisted or broadcast.
     */
    protected function applyState(Party $party, MusicProvider&ProviderPlayback $provider, PlaybackState $state, bool $manualRefresh = false): bool
    {
        $this->refreshLock();
        $previous = $this->status->recall($party);
        if ($this->isDroppedPausedSession($previous, $state)) {
            Log::debug("{$party}: Provider reports nothing while paused, keeping the paused track");
            $this->status->markSynced($party);

            return true;
        }
        $seeked = $previous !== null && $previous->differsOnlyInProgress($state) && $this->deviatesFromExtrapolation($previous, $state);
        $this->seekDetected = $seeked;
        $progressOnly = $previous !== null
            && ! $seeked
            && $previous->differsOnlyInProgress($state)
            && $party->playback_received_at !== null
            && $party->playback_received_at->greaterThan(now()->subSeconds($this->receivedHeartbeatSeconds($state->source)));
        $this->status->remember($party, $state);
        $this->status->markSynced($party);
        if ($progressOnly) {
            if ($party->active && ($manualRefresh || ! Cache::has($this->queueFullKey($party)))) {
                $this->selectAndRememberFull($party, $manualRefresh ? QueueCheckReason::ManualRefresh : QueueCheckReason::Update);
            }

            return true;
        }

        PartyDashboardCache::forgetPlayback($party);
        $party->playback_source = $state->source;
        $party->playback_received_at = ($state->connectionStatus === null || $state->connectionStatus === PlaybackConnectionStatus::Connected)
            && ($state->source !== PlaybackSource::Encore || $state->isActive()) ? now() : null;
        $party->playback_sampled_at = Carbon::instance($state->sampledAt);

        if (! $party->active) {
            Log::debug("{$party}: Party is not active");
            // Still update current song, in case they're using it manually and still want it reflected on screen
            $this->updateCurrentTrack($party, $provider, $state);
            $party->save();

            return false;
        }

        try {
            $this->updateCurrentTrack($party, $provider, $state);
            $this->selectAndRememberFull($party, match (true) {
                $manualRefresh => QueueCheckReason::ManualRefresh,
                $previous?->trackId !== $state->trackId => QueueCheckReason::TrackChanged,
                default => QueueCheckReason::Update,
            });
        } finally {
            $this->touchLastUpdated($party);
        }
        Log::info("{$party}: Finished updating state");

        return false;
    }

    /**
     * Spotify forgets a paused session after a while and then reports nothing, which must not erase the track and position a resume needs.
     */
    protected function isDroppedPausedSession(?PlaybackState $previous, PlaybackState $state): bool
    {
        return $state->trackId === null
            && ! $state->source->isPushed()
            && $previous?->trackId !== null
            && ! $previous->isPlaying;
    }

    /**
     * How stale the persisted received-at may get before a progress-only state refreshes it, a third of the freshness window health checks use.
     */
    protected function receivedHeartbeatSeconds(PlaybackSource $source): int
    {
        return intdiv($source->isPushed() ? Party::PUSHED_PLAYBACK_FRESH_SECONDS : self::POLLING_FRESH_SECONDS, 3);
    }

    protected function touchLastUpdated(Party $party): void
    {
        $party->last_updated_at = now();
        $party->save();
    }

    protected function updateCurrentTrack(Party $party, MusicProvider $provider, PlaybackState $state): void
    {
        Log::debug("{$party}: Updating current song");

        if ($state->trackId === null) {
            if ($party->song_id) {
                Log::info("{$party}: Not playing anything");
                $party->song_id = null;
                $party->song_started_at = null;
                $party->save();
            }

            return;
        }

        if ($state->deviceId !== null && $state->deviceId !== $party->recent_device_id) {
            $party->recent_device_id = $state->deviceId;
        }

        $song = Song::where(['provider_id' => $party->provider_id, 'provider_track_id' => $state->trackId])->first();
        if ($song === null) {
            $unknownKey = $state->source->isPushed() ? "unknown-track:{$party->provider_id}:{$state->trackId}" : null;
            $track = $unknownKey !== null && Cache::has($unknownKey) ? null : $provider->getTrack($state->trackId);
            if ($track === null) {
                if ($unknownKey !== null) {
                    Cache::put($unknownKey, true, self::UNKNOWN_TRACK_SECONDS);
                }
                Log::warning("{$party}: Unable to resolve playing track {$state->trackId}");

                return;
            }
            $song = Song::fromTrack($track);
        }

        if ($song->id != $party->song_id) {
            Log::info("{$party}: Updating current song to {$song}");
            $party->song()->associate($song);
            $party->song_started_at = Carbon::instance($state->sampledAt->subMillis($state->progressMs));

            $playedSong = new PlayedSong;
            $playedSong->song()->associate($song);
            $playedSong->party()->associate($party);
            $playedSong->played_at = $party->song_started_at;
            $playedSong->relinked_from = $state->linkedFromId;
            $playedSong->findRequestedSong();
            $playedSong->save();
        }

        if ($party->isDirty()) {
            $party->save();
        }
    }

    protected function forcePlayback(Party $party, MusicProvider&ProviderPlayback $provider, ?PlaybackState $state): ?PlaybackState
    {
        if (! $party->force || ! $party->device_id) {
            return $state;
        }

        if ($state?->trackId !== null) {
            if ($state->isPlaying) {
                return $state;
            }
            if ($party->song && $state->trackId === $party->song->provider_track_id && $state->deviceId === $party->device_id) {
                // Our current song, on our device, and it's paused. Let's not play anything - they can control it using the webpage
                return $state;
            }
        }

        $remembered = $this->status->recall($party);
        if ($party->song !== null && $remembered !== null && ! $remembered->isPlaying && $remembered->trackId === $party->song->provider_track_id) {
            return $state;
        }

        $trackId = $state?->trackId;
        if ($trackId === null && $party->song !== null) {
            $trackId = $party->song->provider_track_id;
        }
        foreach ($provider->devices() as $device) {
            if ($device->id === $party->device_id) {
                Log::info("{$party}: Forcing playback on {$device->name}");
                $track = $trackId === null ? null : $this->trackFor($party, $provider, $trackId);
                if ($track === null) {
                    $provider->play($party->device_id);
                } else {
                    $provider->playInContext(app(ContextPlaylist::class)->ensure($party, $provider), $track, $party->device_id);
                }

                return $provider->currentPlayback();
            }
        }

        return $state;
    }

    /**
     * Progress-only frames can arrive every second, so once the queue is found full they skip re-reading it for a short window.
     */
    private function selectAndRememberFull(Party $party, QueueCheckReason $reason): void
    {
        if ($this->selector->run($party, $reason)) {
            Cache::put($this->queueFullKey($party), true, self::PROGRESS_SELECT_SECONDS);
        }
    }

    private function queueFullKey(Party $party): string
    {
        return "party-queue-full:{$party->id}";
    }
}
