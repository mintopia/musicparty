<?php

namespace App\Services\Playback;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class WebPlayerGrants
{
    public function key(string $socketId, string $channel): string
    {
        return "webplayer-grant:{$socketId}:{$channel}";
    }

    public function record(string $socketId, string $channel, User $user): void
    {
        if ($socketId !== '') {
            Cache::put($this->key($socketId, $channel), $user->id, now()->addDay());
        }
    }

    public function userIdFor(string $socketId, string $channel): ?int
    {
        $userId = Cache::get($this->key($socketId, $channel));

        return is_numeric($userId) ? (int) $userId : null;
    }
}
