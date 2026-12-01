<?php

namespace App\Jobs;

use App\Exceptions\ProviderBackoffException;
use App\Exceptions\ProviderRelinkRequiredException;
use App\Jobs\Concerns\ReleasesOnProviderBackoff;
use App\Models\Party;
use App\Services\FallbackPlaylist;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RefreshFallbackPlaylist implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ReleasesOnProviderBackoff;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public int $maxExceptions = 3;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return (string) $this->party->getKey();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(5);
    }

    public function __construct(protected Party $party)
    {
        $this->onQueue('partyupdates');
    }

    public function handle(FallbackPlaylist $fallbackPlaylist): void
    {
        try {
            $fallbackPlaylist->refresh($this->party);
        } catch (ProviderBackoffException $e) {
            $this->releaseForBackoff($e);
        } catch (ProviderRelinkRequiredException) {
            Log::warning("{$this->party}: relink required, fallback playlist not refreshed");
        }
    }
}
