<?php

namespace App\Events\UpcomingSong;

use App\Models\UpcomingSong;
use App\Services\Queue\QueueListing;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UpdatedEvent implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    protected int $version;

    public function __construct(protected UpcomingSong $song)
    {
        $this->version = (int) (microtime(true) * 1_000_000);
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $data = $this->song->toApi();
        $data['id'] = $this->song->id;
        $data['created_at'] = $this->song->created_at?->toIso8601String();
        $data['updated_at'] = $this->song->updated_at?->toIso8601String();
        $data['vote'] = null;
        $data['version'] = $this->version;
        $data += app(QueueListing::class)->placement($this->song->party, $this->song->id) ?? [];

        return $data;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("party.{$this->song->party->code}"),
        ];
    }
}
