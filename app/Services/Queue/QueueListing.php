<?php

namespace App\Services\Queue;

use App\Metrics\RequestPhases;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Mods\ModExtensions;
use App\Services\QueueSelector;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Pages through the Party's waiting Requests in the order the selector ranks them. Held Requests (not yet released) sit at
 * their score's place and are flagged as held; a scheduled Request only goes first once it is due.
 */
class QueueListing
{
    private const int CACHE_SECONDS = 600;

    private const int LOCK_SECONDS = 10;

    public function __construct(
        private readonly QueueSelector $selector,
        private readonly ModExtensions $mods,
        private readonly int $lockWaitSeconds = 2,
    ) {}

    public function position(Party $party, UpcomingSong $request): ?int
    {
        $index = array_search($request->id, self::listed($this->selector->rankedQueue($party, includeHeld: true))['order'], true);

        return $index === false ? null : $index + 1;
    }

    /**
     * @return array{position: int, held: bool, random_order?: bool}|null
     */
    public function placement(Party $party, int $requestId): ?array
    {
        $ranked = $this->ranked($party);
        $index = array_search($requestId, $ranked['order'], true);
        if ($index === false) {
            return null;
        }

        return [
            'position' => $index + 1,
            'held' => in_array($requestId, $ranked['held'], true),
        ] + ($party->weighted ? ['random_order' => true] : []);
    }

    public static function forget(int $partyId): void
    {
        // New generation, not a delete: a recompute already running stores under the dead key instead of resurrecting a stale ranking.
        Cache::forever(self::generationKey($partyId), (string) Str::uuid7());
    }

    /**
     * Opaque token that changes whenever the ranking or any listed Request may have changed. Time-ordered, so a later token sorts after an earlier one.
     */
    public static function version(int $partyId): string
    {
        $key = self::generationKey($partyId);
        Cache::add($key, (string) Str::uuid7());

        return (string) Cache::get($key);
    }

    public static function lockName(int $partyId): string
    {
        return "queue-listing:lock:{$partyId}";
    }

    /**
     * @return array{items: Collection<int, UpcomingSong>, total: int, random_order: bool, placements: array<int, array{position: int, held: bool, random_order?: bool}>}
     */
    public function page(Party $party, int $offset, int $limit): array
    {
        $ranked = $this->ranked($party);
        $ordered = $ranked['order'];
        $slice = array_slice($ordered, $offset, $limit);

        $loaded = UpcomingSong::query()
            ->whereIn('id', $slice)
            ->with(['user', 'song.album', 'song.artists'])
            ->withExists(UpcomingSong::othersVoted())
            ->get()
            ->each(fn (UpcomingSong $request): UpcomingSong => $request->setRelation('party', $party))
            ->keyBy('id');
        $items = new EloquentCollection(array_values(array_filter(array_map(fn (int $id): ?UpcomingSong => $loaded->get($id), $slice))));
        $this->mods->preloadDecorations($party, $items);

        $randomOrder = (bool) $party->weighted;
        $heldIds = array_flip($ranked['held']);

        $placements = [];
        foreach ($items as $index => $request) {
            $placements[$request->id] = [
                'position' => $offset + $index + 1,
                'held' => isset($heldIds[$request->id]),
            ] + ($randomOrder ? ['random_order' => true] : []);
        }

        return ['items' => $items, 'total' => count($ordered), 'random_order' => $randomOrder, 'placements' => $placements];
    }

    /**
     * @return array{order: list<int>, held: list<int>}
     */
    private function ranked(Party $party): array
    {
        $key = self::cacheKey($party->id);
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $remember = fn (): array => Cache::remember($key, self::CACHE_SECONDS, fn (): array => self::listed($this->selector->rankedQueue($party, includeHeld: true)));

        $phases = app(RequestPhases::class);
        $waitStarted = now()->getPreciseTimestamp(6) / 1e6;

        try {
            $lock = Cache::lock(self::lockName($party->id), self::LOCK_SECONDS);
            if ($lock instanceof Lock) {
                // Recompute takes tens of ms; the default 250 ms poll would hold waiting workers far longer.
                $lock->betweenBlockedAttemptsSleepFor(25);
            }

            $lock->block($this->lockWaitSeconds);
        } catch (LockTimeoutException) {
            $phases->addLockWait(now()->getPreciseTimestamp(6) / 1e6 - $waitStarted);

            return $remember();
        }

        $phases->addLockWait(now()->getPreciseTimestamp(6) / 1e6 - $waitStarted);

        try {
            return $remember();
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array{ready: Collection<int, UpcomingSong>, held: Collection<int, UpcomingSong>, scores: array<int, int>}  $queue
     * @return array{order: list<int>, held: list<int>}
     */
    private static function listed(array $queue): array
    {
        $scores = $queue['scores'];
        $key = fn (UpcomingSong $request, bool $ready): array => [
            $ready && $request->scheduled_for !== null ? 0 : 1,
            $ready ? $request->scheduled_for : null,
            -$scores[$request->id],
            $request->created_at,
            $request->id,
        ];
        $entries = $queue['ready']->map(fn (UpcomingSong $request): array => [$request, $key($request, true)])
            ->concat($queue['held']->map(fn (UpcomingSong $request): array => [$request, $key($request, false)]))
            ->sort(fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return [
            'order' => array_values($entries->map(fn (array $entry): int => (int) $entry[0]->id)->all()),
            'held' => array_values($queue['held']->map(fn (UpcomingSong $request): int => (int) $request->id)->all()),
        ];
    }

    private static function cacheKey(int $partyId): string
    {
        return "queue-listing:v3:{$partyId}:".self::version($partyId);
    }

    private static function generationKey(int $partyId): string
    {
        return "queue-listing:generation:{$partyId}";
    }
}
