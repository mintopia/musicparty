<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;

/**
 * A made-up Request Flagged message for Send test: same shape as the real one, no database record behind it.
 */
class SampleFlaggedMessage implements NotificationMessage
{
    public function __construct(private readonly Party $party) {}

    public function isCurrent(): bool
    {
        return true;
    }

    public function discord(): array
    {
        return [
            'embeds' => [[
                'title' => 'Sample Track',
                'description' => "Sample Artist\nRequested by Sample Guest\nFlagged: Sample reason\nReview it in [Moderation]({$this->moderationUrl()})",
                'color' => RequestFlaggedMessage::COLOUR,
                'author' => ['name' => 'Request Flagged'],
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        return [
            'track' => ['id' => 'sample-track', 'name' => 'Sample Track', 'url' => null, 'artists' => ['Sample Artist']],
            'requested_by' => 'Sample Guest',
            'reason' => 'Sample reason',
            'moderation_url' => $this->moderationUrl(),
        ];
    }

    private function moderationUrl(): string
    {
        return route('parties.flagged.index', $this->party->code);
    }
}
