<?php

namespace App\Services\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\ProblemState;
use App\Models\Party;
use App\Models\PartyNotification;
use App\Models\PartyProblemEvent;
use App\Services\Dashboard\PartyAttention;

/**
 * Compares a Party's current Dashboard issues with the last-known set and posts only the transitions.
 */
class ProblemMonitor
{
    public function __construct(private readonly PartyAttention $attention, private readonly NotificationDispatcher $dispatcher) {}

    /**
     * @return list<int> the Parties with an enabled Problems Notification
     */
    public function monitoredPartyIds(): array
    {
        $ids = PartyNotification::query()
            ->where('event', NotificationEvent::Problems)
            ->where('enabled', true)
            ->pluck('party_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values($ids);
    }

    public function check(Party $party): void
    {
        $current = [];
        foreach ($this->attention->issues($party) as $issue) {
            $current[(string) $issue['code']] = $issue;
        }
        $known = $this->knownIssues($party);

        foreach ($current as $code => $issue) {
            if (! isset($known[$code])) {
                $this->record($party, $code, ProblemState::Started, (string) $issue['fact'], (string) $issue['detail']);
            }
        }
        foreach ($known as $code => $event) {
            if (! isset($current[$code])) {
                $this->record($party, $code, ProblemState::Cleared, $event->fact, $event->detail);
            }
        }
    }

    /**
     * Drops the stored issue set, so re-enabling Problems starts from the Dashboard as it is now instead of replaying stale transitions.
     */
    public function forget(Party $party): void
    {
        PartyProblemEvent::query()->where('party_id', $party->id)->delete();
    }

    /**
     * @return array<string, PartyProblemEvent> the issues whose latest event is a start
     */
    private function knownIssues(Party $party): array
    {
        $latest = [];
        foreach (PartyProblemEvent::query()->where('party_id', $party->id)->orderBy('id')->get() as $event) {
            $latest[$event->code] = $event;
        }

        return array_filter($latest, fn (PartyProblemEvent $event): bool => $event->kind === ProblemState::Started);
    }

    private function record(Party $party, string $code, ProblemState $kind, string $fact, string $detail): void
    {
        $event = PartyProblemEvent::query()->create(['party_id' => $party->id, 'code' => $code, 'kind' => $kind, 'fact' => $fact, 'detail' => $detail]);
        $this->dispatcher->dispatch($party, NotificationEvent::Problems, $event->id);
    }
}
