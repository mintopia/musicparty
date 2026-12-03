<?php

namespace App\Console\Commands;

use App\Services\Artwork\ArtworkFetcher;
use Illuminate\Console\Command;

class ArtworkPrune extends Command
{
    public const int MAX_AGE_DAYS = 30;

    /**
     * @var string
     */
    protected $signature = 'artwork:prune';

    /**
     * @var string
     */
    protected $description = 'Delete cached artwork that has not been refreshed in 30 days';

    public function handle(ArtworkFetcher $fetcher): int
    {
        $disk = $fetcher->disk();
        $cutoff = now()->subDays(self::MAX_AGE_DAYS)->getTimestamp();
        $deleted = 0;
        foreach ($disk->allFiles() as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
                $deleted++;
            }
        }
        $this->info("Pruned {$deleted} cached artwork files.");

        return self::SUCCESS;
    }
}
