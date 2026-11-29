<?php

namespace App\Console\Commands;

use App\Jobs\RefreshPartyPlayback;
use App\Models\Party;
use Illuminate\Console\Command;

class PartyUpdateState extends Command
{
    /**
     * @var string
     */
    protected $signature = 'party:updatestate {code : The Party code} {--sync : Run the update now instead of queueing it}';

    /**
     * @var string
     */
    protected $description = 'Force a playback state update for a party, queued unless --sync is given';

    public function handle(): int
    {
        $party = Party::whereCode((string) $this->argument('code'))->first();
        if (! $party) {
            $this->error("Unable to find party with code {$this->argument('code')}");

            return self::FAILURE;
        }

        if ($this->option('sync')) {
            RefreshPartyPlayback::dispatchSync($party);
            $this->info("{$party}: Playback state updated");

            return self::SUCCESS;
        }

        RefreshPartyPlayback::dispatch($party);
        $this->info("{$party}: Playback update queued");

        return self::SUCCESS;
    }
}
