<?php

namespace App\Jobs;

use App\Events\UpcomingSong\UpdatedEvent;
use App\Models\UpcomingSong;
use App\Services\Queue\QueueListing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class BroadcastRequestReady implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(public int $requestId, public int $notBefore)
    {
        $this->onQueue('partyupdates');
    }

    public function uniqueId(): string
    {
        return "{$this->requestId}:{$this->notBefore}";
    }

    public function handle(): void
    {
        $request = UpcomingSong::query()->find($this->requestId);
        if ($request === null || $request->queued_at !== null || $request->flagged_at !== null) {
            return;
        }

        if ($request->not_before === null || $request->not_before->getTimestamp() !== $this->notBefore || $request->not_before->isFuture()) {
            return;
        }

        QueueListing::forget($request->party_id);
        UpdatedEvent::dispatch($request);
    }
}
