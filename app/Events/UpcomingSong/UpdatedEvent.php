<?php

namespace App\Events\UpcomingSong;

use App\Http\Resources\V1\UpcomingSongResource;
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
        $placement = app(QueueListing::class)->placement($this->song->party, $this->song->id);
        $data = UpcomingSongResource::forQueue($this->song, $placement)->resolve();
        $data['version'] = $this->version;

        return $data;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("party.{$this->song->party->code}"),
        ];
    }
}
