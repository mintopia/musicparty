<?php

namespace App\Mods\AiRequestReview;

use App\Models\Party;
use App\Models\UpcomingSong;
use App\Services\Music\Data\Track;
use App\Services\QueueSelector;
use App\Services\Requests\RequestContext;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class PartyQueueSummary
{
    public const UPCOMING_LIMIT = 20;

    public const REQUESTER_WAITING_LIMIT = 10;

    public function __construct(protected QueueSelector $queue) {}

    /**
     * @return array{requester_waiting: list<array{title: string, artist: string}>, upcoming: list<array{title: string, artist: string}>}
     */
    public function forReview(RequestContext $context, Track $track): array
    {
        $lists = $context->remember('ai-review.queue', fn (): array => $this->lists($context->party, $context->member->user_id));
        $others = fn (array $entry): bool => $entry['track_id'] !== $track->id;
        $present = fn (array $entry): array => ['title' => $entry['title'], 'artist' => $entry['artist']];

        return [
            'requester_waiting' => array_slice(array_map($present, array_values(array_filter($lists['requester_waiting'], $others))), 0, self::REQUESTER_WAITING_LIMIT),
            'upcoming' => array_slice(array_map($present, array_values(array_filter($lists['upcoming'], $others))), 0, self::UPCOMING_LIMIT),
        ];
    }

    /**
     * Fetches one extra row of each list so the track under review can be dropped without leaving a gap.
     *
     * @return array{requester_waiting: list<array{track_id: string, title: string, artist: string}>, upcoming: list<array{track_id: string, title: string, artist: string}>}
     */
    protected function lists(Party $party, ?int $userId): array
    {
        $upcoming = $this->queue->rankedQueue($party)['ready']->take(self::UPCOMING_LIMIT + 1)->values();
        $waiting = $userId === null ? new Collection : $party->upcoming()
            ->whereNull('queued_at')
            ->whereNull('flagged_at')
            ->whereUserId($userId)
            ->with('song.artists')
            ->orderBy('id')
            ->limit(self::REQUESTER_WAITING_LIMIT + 1)
            ->get();
        new EloquentCollection($upcoming->all())->loadMissing('song.artists');

        return [
            'requester_waiting' => $this->entries($waiting),
            'upcoming' => $this->entries($upcoming),
        ];
    }

    /**
     * @param  Collection<int, UpcomingSong>  $requests
     * @return list<array{track_id: string, title: string, artist: string}>
     */
    protected function entries(Collection $requests): array
    {
        return array_values($requests->map(fn (UpcomingSong $request): array => [
            'track_id' => $request->song->provider_track_id,
            'title' => $request->song->name,
            'artist' => $request->song->artists->pluck('name')->implode(', '),
        ])->all());
    }
}
