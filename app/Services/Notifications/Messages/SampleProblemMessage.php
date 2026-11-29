<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;

/**
 * A made-up Problems message for Send test: same shape as a real problem.started one, no database record behind it.
 */
class SampleProblemMessage implements NamesItsEvent, NotificationMessage
{
    public function __construct(private readonly Party $party) {}

    public function isCurrent(): bool
    {
        return true;
    }

    public function eventName(): string
    {
        return 'problem.started';
    }

    public function discord(): array
    {
        return [
            'embeds' => [[
                'title' => 'Sample problem',
                'url' => $this->dashboardUrl(),
                'description' => "This is a sample problem.\n[Open the Dashboard]({$this->dashboardUrl()})",
                'color' => 0xED4245,
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        return [
            'code' => 'sample',
            'fact' => 'Sample problem',
            'detail' => 'This is a sample problem.',
            'dashboard_url' => $this->dashboardUrl(),
        ];
    }

    private function dashboardUrl(): string
    {
        return route('parties.dashboard', $this->party);
    }
}
