<?php

namespace App\Console\Commands;

use App\Models\Party;
use App\Services\Notifications\ProblemMonitor;
use Illuminate\Console\Command;

class PartyProblems extends Command
{
    /**
     * @var string
     */
    protected $signature = 'party:problems';

    /**
     * @var string
     */
    protected $description = 'Post Notifications for Dashboard issues that started or cleared since the last check';

    public function handle(ProblemMonitor $monitor): int
    {
        Party::query()->whereIn('id', $monitor->monitoredPartyIds())->with('user')->each(
            fn (Party $party) => $monitor->check($party)
        );

        return self::SUCCESS;
    }
}
