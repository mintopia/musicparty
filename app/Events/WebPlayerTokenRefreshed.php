<?php

namespace App\Events;

use App\Models\Party;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WebPlayerTokenRefreshed implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public Party $party) {}

    public function broadcastAs(): string
    {
        return 'WebPlayerTokenRefreshed';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("webplayer.{$this->party->code}");
    }
}
