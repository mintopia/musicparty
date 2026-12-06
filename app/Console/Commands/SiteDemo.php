<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoParty;
use Illuminate\Console\Command;

class SiteDemo extends Command
{
    /**
     * @var string
     */
    protected $signature = 'site:demo';

    /**
     * @var string
     */
    protected $description = 'Create the demo Party used for marketing screenshots (safe to re-run)';

    public function handle(DemoParty $demo): int
    {
        if (app()->environment('production')) {
            $this->error('site:demo refuses to run in production.');

            return self::FAILURE;
        }

        $party = $demo->build();
        $this->info("Demo Party ready: {$party->code}");

        return self::SUCCESS;
    }
}
