<?php

namespace App\Services\Dashboard;

use App\Models\Party;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Playback\EncoreConnection;
use Carbon\CarbonInterface;

class PlayerStaleness
{
    public function __construct(private readonly EncoreConnection $encore) {}

    public function isStale(Party $party): bool
    {
        $received = $party->playback_received_at;
        $source = $party->playback_source === PlaybackSource::Encore && ! $party->isEncoreActive() ? null : $party->playback_source;
        if ($received === null || $received->greaterThan(now()->subSeconds(PartyPlayerControl::staleAfterSeconds($source)))) {
            return false;
        }

        return ! $party->isEncoreActive() || $this->encore->isConnected($party) !== true;
    }

    public function words(?CarbonInterface $at): string
    {
        return $at?->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE) ?? 'a while';
    }
}
