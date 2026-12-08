<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Events\UpcomingSong\RemovedEvent;
use App\Exceptions\NoActiveDeviceException;
use App\Exceptions\PlayerRestrictedException;
use App\Exceptions\ProviderUnavailableException;
use App\Metrics\OperationalMetrics;
use App\Models\Party;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Mods\Contracts\ModifiesScore;
use App\Mods\ModExtensions;
use App\Services\Contracts\MusicProvider;
use App\Services\Contracts\ProviderPlayback;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Data\Track;
use App\Services\Music\MusicProviderFactory;
use App\Services\Playback\PartyDashboardCache;
use App\Services\Queue\QueueCheckReason;
use App\Services\Requests\RequestLocks;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Random\Randomizer;
use Throwable;

class QueueSelector
{
    public const QUEUE_LENGTH = 1;

    private const int AMBIGUOUS_SEND_SECONDS = 300;

    private const int WARNING_THROTTLE_SECONDS = 60;

    /** @var array<int, list<ModifiesScore>> */
    protected array $modifiers = [];

    protected bool $selecting = false;

    /** @var array<int, list<array{class-string<ModifiesScore>, Closure(UpcomingSong, int): int}>>|null */
    protected ?array $scorers = null;

    public function __construct(
        protected MusicProviderFactory $providers,
        protected FallbackPlaylist $fallback,
    ) {}

    /**
     * Sends the next Requests to the Player and tops the Party up from its Fallback Playlist.
     * Returns true when the Player's queue was already full, so nothing needed sending.
     */
    public function run(Party $party, QueueCheckReason $reason = QueueCheckReason::Update): bool
    {
        $full = $this->sendNext($party, $reason);
        $this->fallback->backfill($party);

        return $full;
    }

    public function sendNext(Party $party, QueueCheckReason $reason = QueueCheckReason::Update): bool
    {
        $this->modifiers = [];
        $this->selecting = true;
        try {
            return $this->sendNextRequests($party, $reason);
        } finally {
            $this->selecting = false;
            $this->modifiers = [];
        }
    }

    protected function sendNextRequests(Party $party, QueueCheckReason $reason): bool
    {
        $lock = Cache::lock("party.{$party->id}.queue-select", 30);
        if (! $lock->get()) {
            Log::debug("{$party}: Another worker is already selecting");

            return false;
        }

        try {
            return $this->sendNextRequestsLocked($party, $reason);
        } finally {
            $lock->release();
        }
    }

    protected function sendNextRequestsLocked(Party $party, QueueCheckReason $reason): bool
    {
        Log::debug("{$party}: Checking if we need to add tracks to queue");
        $current = $party->fresh() ?? $party;
        $provider = $this->providers->forParty($party, Purpose::Control);
        $state = app(PlaybackStatus::class)->recall($party);
        $played = $this->playedTrackIds($party);
        try {
            $this->reconcileAmbiguousSends($party, $current, $provider);
            if ($reason === QueueCheckReason::ManualRefresh) {
                Cache::forget($this->inFlightKey($party));
            }
            $inFlight = $this->inFlightTrackIds($party, $state, $played);
            $pushed = $reason === QueueCheckReason::TrackChanged && $state?->source === PlaybackSource::WebPlayer ? null : $this->pushedQueue($current, $state);
            if ($pushed !== null && $state !== null) {
                $inFlight = $this->dropReportedFromInFlight($party, $inFlight, $pushed);
                $depth = count(array_unique([...array_filter($pushed, fn (string $id): bool => $id !== $state->trackId), ...$inFlight]));
                $held = $state->source->reportsWholeQueue()
                    ? fn (): ?array => $state->trackId === null ? null : [$state->trackId, ...$pushed]
                    : null;
            } else {
                $depth = $provider->queueDepth($played);
                $read = null;
                $held = function () use ($provider, &$read): ?array {
                    $read ??= ['ids' => $provider->heldTrackIds()];

                    return $read['ids'];
                };
                if ($inFlight !== []) {
                    $inFlight = $this->dropReportedFromInFlight($party, $inFlight, $held() ?? []);
                }
                $depth = $this->withInFlight($depth, $inFlight);
            }
            if ($held !== null && $depth < self::QUEUE_LENGTH) {
                $this->deleteSentRequestsGoneFromPlayer($party, $held, $inFlight);
            }
        } catch (ProviderUnavailableException $exception) {
            $this->warnSendSkippedOncePerWindow($party, "could not read the queue: {$this->describe($exception)}");

            return false;
        }
        Log::debug("{$party}: Queue contains {$depth} tracks after the current one");
        $toAdd = self::QUEUE_LENGTH - $depth;
        if ($toAdd < 1) {
            Log::debug("{$party}: No tracks to add");

            return true;
        }

        Log::debug("{$party}: Adding {$toAdd} tracks to the queue");
        $selected = $this->pick($party, $toAdd);

        if ($selected->isEmpty()) {
            Log::debug("{$party}: Found no songs in the upcoming songs list to backfill");

            return false;
        }

        foreach ($selected as $request) {
            $latest = $request->fresh();
            if ($latest === null) {
                Log::debug("{$party}: {$request->song} was removed before it could be sent to the player");

                continue;
            }
            if ($latest->queued_at !== null) {
                Log::debug("{$party}: {$request->song} was already sent to the player");

                continue;
            }
            $track = $request->song->toTrack();
            try {
                Log::info("{$party}: Adding {$request->song} to queue");
                $this->sendRememberingAmbiguousFailure($party, $provider, $track);
            } catch (NoActiveDeviceException|PlayerRestrictedException|ProviderUnavailableException $exception) {
                $this->warnSendSkippedOncePerWindow($party, "could not send {$request->song} to the player: {$this->describe($exception)}");

                return false;
            }
            $this->markSent($party, $current, $provider, $request, $track);
        }

        return false;
    }

    /**
     * @throws NoActiveDeviceException
     * @throws PlayerRestrictedException
     * @throws ProviderUnavailableException
     */
    protected function sendRememberingAmbiguousFailure(Party $party, MusicProvider&ProviderPlayback $provider, Track $track): void
    {
        try {
            $provider->sendToPlayer($track);
        } catch (ProviderUnavailableException $exception) {
            $this->rememberAmbiguousSend($party, $track->id);

            throw $exception;
        }
    }

    protected function markSent(Party $party, Party $current, MusicProvider&ProviderPlayback $provider, UpcomingSong $request, Track $track): void
    {
        $this->rememberInFlight($party, $track->id);
        $request->queued_at = Carbon::now();
        $request->save();
        if ($request->user_id === null) {
            app(OperationalMetrics::class)->fallbackTrackSent();
        }
        if ($current->history_playlist_id !== null) {
            Log::info("{$party}: Adding {$request->song} to history playlist");
            $provider->appendToPlaylist($current->history_playlist_id, [$track]);
        }
    }

    /**
     * @throws ProviderUnavailableException
     */
    protected function reconcileAmbiguousSends(Party $party, Party $current, MusicProvider&ProviderPlayback $provider): void
    {
        foreach ($this->ambiguousSendIds($party) as $trackId) {
            $queued = $provider->isTrackQueued($trackId);
            $request = $queued ? $this->unsentRequestFor($party, $trackId) : null;
            if ($request !== null) {
                Log::info("{$party}: {$request->song} had already reached the player");
                $this->markSent($party, $current, $provider, $request, $request->song->toTrack());
            }
            $this->forgetAmbiguousSend($party, $trackId);
        }
    }

    /**
     * A Sent Request the Player no longer holds was removed by hand on the Player, so it will never play.
     *
     * @param  callable(): (list<string>|null)  $heldTrackIds
     * @param  list<string>  $inFlight
     *
     * @throws ProviderUnavailableException
     */
    protected function deleteSentRequestsGoneFromPlayer(Party $party, callable $heldTrackIds, array $inFlight): void
    {
        $sent = UpcomingSong::query()
            ->where('party_id', $party->id)
            ->whereNotNull('queued_at')
            ->doesntHave('played')
            ->with('song')
            ->get()
            ->reject(fn (UpcomingSong $request): bool => in_array($request->song->provider_track_id, $inFlight, true));
        if ($sent->isEmpty()) {
            return;
        }
        $held = $heldTrackIds();
        if ($held === null) {
            return;
        }
        foreach ($sent as $request) {
            if (in_array($request->song->provider_track_id, $held, true)) {
                continue;
            }
            $deleted = UpcomingSong::query()->whereKey($request->id)->whereNotNull('queued_at')->doesntHave('played')->delete();
            if ($deleted === 0) {
                continue;
            }
            Log::info("{$party}: {$request->song} was removed from the player, deleting its Request");
            RemovedEvent::dispatch($party, $request->id);
            PartyDashboardCache::forgetPlayback($party);
            $party->pushUpdate();
        }
    }

    protected function unsentRequestFor(Party $party, string $trackId): ?UpcomingSong
    {
        return UpcomingSong::query()
            ->where('party_id', $party->id)
            ->whereNull('queued_at')
            ->whereHas('song', fn ($query) => $query->where('provider_track_id', $trackId))
            ->with('song')
            ->orderBy('id')
            ->first();
    }

    protected function forgetAmbiguousSend(Party $party, string $trackId): void
    {
        $remaining = array_values(array_diff($this->ambiguousSendIds($party), [$trackId]));
        if ($remaining === []) {
            Cache::forget($this->ambiguousKey($party));
        } else {
            Cache::put($this->ambiguousKey($party), $remaining, self::AMBIGUOUS_SEND_SECONDS);
        }
    }

    protected function rememberAmbiguousSend(Party $party, string $trackId): void
    {
        Cache::put($this->ambiguousKey($party), array_values(array_unique([...$this->ambiguousSendIds($party), $trackId])), self::AMBIGUOUS_SEND_SECONDS);
    }

    /**
     * @return list<string>
     */
    protected function ambiguousSendIds(Party $party): array
    {
        $stored = Cache::get($this->ambiguousKey($party));

        return is_array($stored) ? array_values(array_map(strval(...), $stored)) : [];
    }

    protected function ambiguousKey(Party $party): string
    {
        return "party.{$party->id}.queue-ambiguous-sends";
    }

    protected function describe(Throwable $exception): string
    {
        $status = $exception instanceof ProviderUnavailableException ? $exception->upstreamStatus() : null;

        return $status === null ? $exception->getMessage() : "{$exception->getMessage()} (HTTP {$status})";
    }

    protected function warnSendSkippedOncePerWindow(Party $party, string $reason): void
    {
        if (Cache::add("party.{$party->id}.queue-send-warned", true, self::WARNING_THROTTLE_SECONDS)) {
            Log::warning("{$party}: Queue pass stopped, {$reason}; the next frame retries");

            return;
        }

        Log::debug("{$party}: Queue pass stopped again, {$reason}");
    }

    /**
     * The upcoming tracks an active pushed Player reported with its state, so the provider queue need not be read.
     *
     * @return list<string>|null
     */
    protected function pushedQueue(Party $party, ?PlaybackState $state): ?array
    {
        return match ($state?->source) {
            PlaybackSource::Encore => $party->isEncoreActive() ? $state->upcomingTrackIds : null,
            PlaybackSource::WebPlayer => $party->playback_source === PlaybackSource::WebPlayer && $party->hasFreshPushedPlayback() ? $state->upcomingTrackIds : null,
            default => null,
        };
    }

    /**
     * Tracks sent to the player that it may not have reported yet, minus those now current or already played.
     *
     * @param  list<string>  $played
     * @return list<string>
     */
    protected function inFlightTrackIds(Party $party, ?PlaybackState $state, array $played): array
    {
        $stored = Cache::get($this->inFlightKey($party));
        $ids = array_values(array_diff(is_array($stored) ? $stored : [], $played, [$state?->trackId]));
        if ($ids !== $stored) {
            Cache::put($this->inFlightKey($party), $ids, 120);
        }

        return $ids;
    }

    /**
     * @param  list<string>  $inFlight
     * @param  list<string>  $reported
     * @return list<string>
     */
    protected function dropReportedFromInFlight(Party $party, array $inFlight, array $reported): array
    {
        $remaining = array_values(array_diff($inFlight, $reported));
        if ($remaining !== $inFlight) {
            Cache::put($this->inFlightKey($party), $remaining, 120);
        }

        return $remaining;
    }

    /**
     * @param  list<string>  $inFlight
     */
    protected function withInFlight(int $depth, array $inFlight): int
    {
        return $inFlight === [] ? $depth : max($depth, count($inFlight));
    }

    protected function rememberInFlight(Party $party, string $trackId): void
    {
        $stored = Cache::get($this->inFlightKey($party));
        Cache::put($this->inFlightKey($party), array_values(array_unique([...(is_array($stored) ? $stored : []), $trackId])), 120);
    }

    protected function inFlightKey(Party $party): string
    {
        return "party.{$party->id}.queue-in-flight";
    }

    /**
     * Tracks this party played since they were last queued: providers pad an empty queue with the previous track.
     *
     * @return list<string>
     */
    protected function playedTrackIds(Party $party): array
    {
        $queued = UpcomingSong::query()->where('party_id', $party->id)->whereNotNull('queued_at')->doesntHave('played')->select('song_id');
        $playedIds = $party->history()->latest('played_at')->latest('id')->limit(10)->pluck('song_id')->all();

        return array_values(Song::query()->whereIn('id', $playedIds)->whereNotIn('id', $queued)->pluck('provider_track_id')->map(strval(...))->all());
    }

    /**
     * The Requests that would be sent next: Scheduled first, then ranked or weighted.
     *
     * @return Collection<int, UpcomingSong>
     */
    public function pick(Party $party, int $limit): Collection
    {
        return $this->whileSelecting(function () use ($party, $limit): Collection {
            $current = $party->fresh() ?? $party;
            $queue = $this->rankedQueue($party);
            $candidates = $queue['ready'];
            $due = $candidates->filter(fn (UpcomingSong $request): bool => $request->scheduled_for !== null)->take($limit)->values();
            $rest = $candidates->reject(fn (UpcomingSong $request): bool => $request->scheduled_for !== null)->values();
            $remaining = $limit - $due->count();

            return $due->concat($remaining < 1 ? [] : ($current->weighted
                ? $this->selectWeighted($rest, $remaining, $queue['scores'])
                : $this->selectRanked($rest, $remaining)))->values();
        });
    }

    /**
     * The Party's waiting Requests in the order the selector ranks them, computed once with a single Effective Score per Request.
     * Ready Requests are selectable; held ones (only returned when $includeHeld) are released later.
     *
     * @return array{ready: Collection<int, UpcomingSong>, held: Collection<int, UpcomingSong>, scores: array<int, int>}
     */
    public function rankedQueue(Party $party, bool $includeHeld = false): array
    {
        return $this->whileSelecting(function () use ($party, $includeHeld): array {
            $now = Carbon::now();

            $waiting = $party->upcoming()
                ->whereNull('queued_at')
                ->whereNull('flagged_at')
                ->unless($includeHeld, fn ($query) => $query->where(function ($query) use ($now): void {
                    $query->whereNull('not_before')->orWhere('not_before', '<=', $now);
                }))
                ->with('song')
                ->get()
                ->each(fn (UpcomingSong $request): UpcomingSong => $request->setRelation('party', $party));
            $scores = $this->scoreMap($waiting);

            /** @var array{0: Collection<int, UpcomingSong>, 1: Collection<int, UpcomingSong>} $parts */
            $parts = $waiting->partition(fn (UpcomingSong $request): bool => $request->not_before === null || $request->not_before <= $now)->all();

            return [
                'ready' => $this->sortRanked($parts[0], $scores),
                'held' => $this->sortRanked($parts[1], $scores),
                'scores' => $scores,
            ];
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function whileSelecting(callable $callback): mixed
    {
        $wasSelecting = $this->selecting;
        $this->selecting = true;
        try {
            return $callback();
        } finally {
            if (! $wasSelecting) {
                $this->selecting = false;
                $this->modifiers = [];
            }
        }
    }

    /**
     * @param  Collection<int, UpcomingSong>  $requests
     * @return array<int, int>
     */
    public function scoreMap(Collection $requests): array
    {
        $this->scorers = [];
        try {
            $scores = [];
            foreach ($requests as $request) {
                $scores[$request->id] = $this->effectiveScore($request);
            }
        } finally {
            $this->scorers = null;
        }

        return $scores;
    }

    /**
     * @param  Collection<int, UpcomingSong>  $requests
     * @param  array<int, int>  $scores
     * @return Collection<int, UpcomingSong>
     */
    protected function sortRanked(Collection $requests, array $scores): Collection
    {
        $keys = [];
        foreach ($requests as $request) {
            $keys[$request->id] = [$request->scheduled_for === null ? 1 : 0, $request->scheduled_for, -$scores[$request->id], $request->created_at, $request->id];
        }

        return $requests->sort(fn (UpcomingSong $a, UpcomingSong $b): int => $keys[$a->id] <=> $keys[$b->id])->values();
    }

    /**
     * The single step that turns a Request into the score used for selection: the stored score passed through
     * every ModifiesScore mod enabled for the Request's Party. Each mod resolves its settings once per Party per ranking.
     */
    public function effectiveScore(UpcomingSong $request): int
    {
        $scorers = $this->scorers === null
            ? $this->scorersFor($request->party)
            : $this->scorers[$request->party->id] ??= $this->scorersFor($request->party);

        return $this->applyScorers($scorers, $request);
    }

    /**
     * @return list<array{class-string<ModifiesScore>, Closure(UpcomingSong, int): int}>
     */
    protected function scorersFor(Party $party): array
    {
        $scorers = [];
        foreach ($this->scoreModifiers($party) as $modifier) {
            try {
                $scorers[] = [$modifier::class, $modifier->scoreModifier($party)];
            } catch (Throwable $exception) {
                Log::warning("{$party}: Mod ".$modifier::class." failed to prepare its score modifier: {$exception->getMessage()}");
            }
        }

        return $scorers;
    }

    /**
     * @param  list<array{class-string<ModifiesScore>, Closure(UpcomingSong, int): int}>  $scorers
     */
    protected function applyScorers(array $scorers, UpcomingSong $request): int
    {
        $score = $request->score;
        foreach ($scorers as [$class, $scorer]) {
            try {
                $score = $scorer($request, $score);
            } catch (Throwable $exception) {
                Log::warning("{$request->party}: Mod {$class} failed to modify a score: {$exception->getMessage()}");
            }
        }

        return $score;
    }

    /**
     * @return list<ModifiesScore>
     */
    protected function scoreModifiers(Party $party): array
    {
        if (! $this->selecting) {
            return app(ModExtensions::class)->for($party, ModifiesScore::class);
        }

        return $this->modifiers[$party->id] ??= app(ModExtensions::class)->for($party, ModifiesScore::class);
    }

    /**
     * Adds a Request to the Party's Queue; the entry point for core features and mods. Reuses a waiting Request for the Song.
     *
     * @param  array<string, mixed>  $attributes  Request attributes such as not_before, score_adjustment. A null $user makes a system Request.
     */
    public function addRequest(Party $party, Song $song, ?User $user = null, array $attributes = []): UpcomingSong
    {
        return $this->withRequestLock($party, fn (): UpcomingSong => $this->addRequestLocked($party, $song, $user, $attributes));
    }

    /**
     * Runs $callback holding the Party's request lock, which serialises every path that creates Requests. Re-entrant within one call stack, as cache locks are not.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withRequestLock(Party $party, Closure $callback, ?int $waitSeconds = null): mixed
    {
        return app(RequestLocks::class)->run($party, $callback, $waitSeconds);
    }

    /**
     * addRequest for callers already inside withRequestLock.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function addRequestLocked(Party $party, Song $song, ?User $user = null, array $attributes = []): UpcomingSong
    {
        $request = $party->upcoming()->whereNull('queued_at')->where('song_id', $song->id)->first() ?? new UpcomingSong;
        if (! $request->exists) {
            $request->party()->associate($party);
            $request->song()->associate($song);
            $request->user()->associate($user);
        }
        $request->forceFill($attributes);
        $request->score = (int) $request->score_adjustment + ($request->exists ? (int) $request->votes()->sum('value') : 0);
        $request->save();
        $request->updateScore();

        return $request;
    }

    /**
     * @param  Collection<int, UpcomingSong>  $candidates
     * @return Collection<int, UpcomingSong>
     */
    protected function selectRanked(Collection $candidates, int $limit): Collection
    {
        return $candidates->take($limit)->values();
    }

    /**
     * Draws by cumulative Effective Score, then fills any shortfall in ranked order.
     *
     * @param  Collection<int, UpcomingSong>  $candidates
     * @param  array<int, int>  $scores
     * @return Collection<int, UpcomingSong>
     */
    protected function selectWeighted(Collection $candidates, int $limit, array $scores): Collection
    {
        $randomizer = app(Randomizer::class);
        $pool = collect($randomizer->shuffleArray(
            $candidates->filter(fn (UpcomingSong $request): bool => $scores[$request->id] > 0)->sortBy('id')->values()->all()
        ));
        $selected = new Collection;

        for ($i = 0; $i < $limit; $i++) {
            $sum = $pool->sum(fn (UpcomingSong $request): int => $scores[$request->id]);
            $random = $randomizer->getInt(0, (int) $sum);
            foreach ($pool as $index => $request) {
                $random -= $scores[$request->id];
                if ($random <= 0) {
                    $pool->forget($index);
                    $selected->push($request);
                    break;
                }
            }
        }

        $remaining = $limit - $selected->count();
        if ($remaining > 0) {
            $chosen = $selected->pluck('id');
            $selected = $selected->concat(
                $candidates->reject(fn (UpcomingSong $request): bool => $chosen->contains($request->id))->take($remaining)
            );
        }

        return $selected->values();
    }
}
