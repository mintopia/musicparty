<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;

/**
 * A made-up track message for Send test: same shape as the real Track Playing and Request Added ones, no database record behind it.
 */
class SampleTrackMessage implements NotificationMessage
{
    public function __construct(private readonly Party $party, private readonly bool $includeSource = false) {}

    public function isCurrent(): bool
    {
        return true;
    }

    public function discord(): array
    {
        return [
            'embeds' => [[
                'title' => 'Sample Track',
                'description' => "Sample Artist · Sample Album\nRequested by Sample Guest",
                'color' => 0x206BC4,
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        return [
            'track' => [
                'id' => 'sample-track',
                'name' => 'Sample Track',
                'url' => null,
                'artists' => ['Sample Artist'],
                'album' => ['name' => 'Sample Album', 'image_url' => ''],
                'length_ms' => 180000,
            ],
            'requested_by' => 'Sample Guest',
        ] + ($this->includeSource ? ['source' => 'request'] : []);
    }
}
