<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;
use App\Models\PartyProblemEvent;

class ProblemMessage implements NamesItsEvent, NotificationMessage
{
    private const int RED = 0xED4245;

    private const int GREEN = 0x57F287;

    private ?PartyProblemEvent $event = null;

    public function __construct(private readonly Party $party, private readonly int $problemEventId) {}

    public function isCurrent(): bool
    {
        return PartyProblemEvent::query()->whereKey($this->problemEventId)->exists();
    }

    public function eventName(): string
    {
        return $this->event()->kind === PartyProblemEvent::STARTED ? 'problem.started' : 'problem.cleared';
    }

    public function discord(): array
    {
        $event = $this->event();
        $started = $event->kind === PartyProblemEvent::STARTED;

        return [
            'embeds' => [array_filter([
                'title' => $started ? $event->fact : "Resolved: {$event->fact}",
                'url' => $this->dashboardUrl(),
                'description' => $started ? "{$event->detail}\n[Open the Dashboard]({$this->dashboardUrl()})" : null,
                'color' => $started ? self::RED : self::GREEN,
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ], fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        $event = $this->event();

        return [
            'code' => $event->code,
            'fact' => $event->fact,
            'detail' => $event->detail,
            'dashboard_url' => $this->dashboardUrl(),
        ];
    }

    private function event(): PartyProblemEvent
    {
        return $this->event ??= PartyProblemEvent::query()->findOrFail($this->problemEventId);
    }

    private function dashboardUrl(): string
    {
        return route('parties.dashboard', $this->party);
    }
}
