<?php

namespace App\Jobs;

use App\Exceptions\ProviderBackoffException;
use App\Exceptions\ProviderRelinkRequiredException;
use App\Jobs\Concerns\ReleasesOnProviderBackoff;
use App\Models\Party;
use App\Services\Playback\PartyDashboardCache;
use App\Services\PlaybackSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * One operator-requested poll of the Music Provider. Unlike PartyUpdate it never reschedules, so it cannot start a second poll chain.
 */
class RefreshPartyPlayback implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ReleasesOnProviderBackoff;
    use SerializesModels;

    public const int UNIQUE_SECONDS = 10;

    public bool $deleteWhenMissingModels = true;

    public int $maxExceptions = 3;

    public int $uniqueFor = self::UNIQUE_SECONDS;

    public function __construct(protected Party $party)
    {
        $this->onQueue('partyupdates');
    }

    public function uniqueId(): string
    {
        return (string) $this->party->id;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [2, 5, 15];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinute();
    }

    public function handle(PlaybackSync $sync): void
    {
        try {
            Log::debug("{$this->party}: Manual playback refresh");
            if (! $sync->sync($this->party, force: true)) {
                $this->release(2);

                return;
            }
        } catch (ProviderBackoffException $e) {
            $this->releaseForBackoff($e);

            return;
        } catch (ProviderRelinkRequiredException) {
            Log::warning("{$this->party}: provider needs re-linking, manual refresh abandoned");
        }

        PartyDashboardCache::forget($this->party);
    }
}
