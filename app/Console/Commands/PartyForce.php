<?php

namespace App\Console\Commands;

use App\Models\Party;
use App\Services\Music\MusicProviderFactory;
use App\Services\PlaybackControl;
use App\Services\PlaybackStatus;
use App\Services\PlaybackSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PartyForce extends Command
{
    /**
     * @var string
     */
    protected $signature = 'party:force {code?}';

    /**
     * @var string
     */
    protected $description = 'Check any non-polling forced playback parties and start them if possible';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(15);
        $query = Party::whereActive(true)->wherePoll(false)->whereForce(true)->whereNotNull('device_id')->where('last_updated_at', '<', $cutoff);
        $code = $this->argument('code');
        if (is_string($code)) {
            $party = $query->whereCode($code)->first();
            if (! $party) {
                $this->error("Unable to find suitable party with code {$code}");

                return self::FAILURE;
            }

            return $this->processParty($party);
        }

        $query->chunk(50, function ($chunk) {
            foreach ($chunk as $party) {
                try {
                    $this->processParty($party);
                } catch (Throwable $e) {
                    Log::warning("{$party}: party:force failed, continuing", ['exception' => $e]);
                }
            }
        });

        return self::SUCCESS;
    }

    protected function processParty(Party $party): int
    {
        if (! $party->user->accounts()->whereHas('provider', fn ($query) => $query->whereCode('spotify'))->exists()) {
            $this->output->writeln("{$party}: Creator has no linked Spotify account, skipping");

            return self::SUCCESS;
        }

        if (app(MusicProviderFactory::class)->partyNeedsRelink($party)) {
            $this->output->writeln("{$party}: Provider needs re-linking, skipping");

            return self::SUCCESS;
        }

        $this->output->writeln("{$party}: Checking to see if we can play this party");
        if ($party->hasFreshPushedPlayback()) {
            if (app(PlaybackStatus::class)->recall($party)?->trackId !== null) {
                $this->output->writeln('A pushed Player already holds a track, leaving it');
            } else {
                $this->output->writeln('A pushed Player is active, sending play');
                app(PlaybackControl::class)->perform($party, 'play');
            }
            $this->output->writeln("{$party}: Done");

            return self::SUCCESS;
        }

        foreach (app(PlaybackControl::class)->devices($party) as $device) {
            if ($device->id === $party->device_id) {
                $this->output->writeln('Device is online, starting party');
                app(PlaybackSync::class)->sync($party);
            }
        }
        $this->output->writeln("{$party}: Done");

        return self::SUCCESS;
    }
}
