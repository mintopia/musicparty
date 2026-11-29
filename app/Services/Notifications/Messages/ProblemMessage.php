<?php

namespace App\Services\Notifications\Messages;

use App\Enums\NotificationColour;
use App\Enums\ProblemState;
use App\Models\Party;
use App\Models\PartyProblemEvent;

class ProblemMessage extends NotificationMessage
{
    private ?PartyProblemEvent $event = null;

    public static function sample(Party $party): static
    {
        $message = new static($party);
        $message->event = (new PartyProblemEvent)->forceFill([
            'code' => 'sample',
            'kind' => ProblemState::Started,
            'fact' => 'Sample problem',
            'detail' => 'This is a sample problem.',
        ]);

        return $message;
    }

    public function isCurrent(): bool
    {
        return PartyProblemEvent::query()->whereKey($this->subjectId)->exists();
    }

    public function eventName(): string
    {
        return $this->event()->kind === ProblemState::Started ? 'problem.started' : 'problem.cleared';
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

    protected function embed(): array
    {
        $event = $this->event();
        $started = $event->kind === ProblemState::Started;

        return [
            'title' => $started ? $event->fact : "Resolved: {$event->fact}",
            'url' => $this->dashboardUrl(),
            'description' => $started ? "{$event->detail}\n[Open the Dashboard]({$this->dashboardUrl()})" : null,
            'color' => ($started ? NotificationColour::Alert : NotificationColour::Recovered)->value,
        ];
    }

    private function event(): PartyProblemEvent
    {
        return $this->event ??= PartyProblemEvent::query()->findOrFail($this->subjectId);
    }

    private function dashboardUrl(): string
    {
        return route('parties.dashboard', $this->party);
    }
}
