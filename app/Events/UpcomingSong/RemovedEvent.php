<?php

namespace App\Events\UpcomingSong;

use App\Models\Party;
use App\Services\Queue\QueueListing;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RemovedEvent implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    protected int $version;

    protected string $queueVersion;

    public function __construct(protected Party $party, protected int $id, protected bool $played = false)
    {
        $this->version = (int) (microtime(true) * 1_000_000);
        $this->queueVersion = QueueListing::version($party->id);
    }

    /** @return array{id: int, played: bool, version: int, queue_version: string} */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->id,
            'played' => $this->played,
            'version' => $this->version,
            'queue_version' => $this->queueVersion,
        ];
    }

    public function broadcastOn()
    {
        return new PrivateChannel("party.{$this->party->code}");
    }
}
