<?php

namespace App\Listeners;

use App\Jobs\ApplyPushedPlaybackState;
use App\Jobs\RequestEncoreState;
use App\Models\Party;
use App\Models\User;
use App\Services\Playback\EncoreConnection;
use App\Services\Playback\PushedStateRouter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Reverb\Contracts\Connection;
use Laravel\Reverb\Events\ChannelRemoved;
use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Protocols\Pusher\Contracts\ChannelManager;

class DispatchPushedPlaybackState
{
    private const int TOUCH_THROTTLE_SECONDS = 5;

    private const int FRAME_LIMIT = 60;

    private const int FRAME_WINDOW_SECONDS = 10;

    private const string WEBPLAYER_PREFIX = 'private-webplayer.';

    private const string ENCORE_PREFIX = 'private-encore.';

    /** @var array<string, string> */
    private static array $partyCodeByConnectionId = [];

    /** @var array<string, int> */
    private static array $lastTouch = [];

    /** @var array<string, array{int, int}> */
    private static array $frameWindows = [];

    public static function reset(): void
    {
        self::$frameWindows = [];
        self::$partyCodeByConnectionId = [];
        self::$lastTouch = [];
    }

    public static function grantKey(string $socketId, string $channel): string
    {
        return "webplayer-grant:{$socketId}:{$channel}";
    }

    public static function recordGrant(string $socketId, string $channel, User $user): void
    {
        if ($socketId !== '') {
            Cache::put(self::grantKey($socketId, $channel), $user->id, now()->addDay());
        }
    }

    public function handleChannelRemoved(ChannelRemoved $event): void
    {
        $name = $event->channel->name();
        if (! str_starts_with($name, self::ENCORE_PREFIX)) {
            return;
        }

        $code = substr($name, strlen(self::ENCORE_PREFIX));
        self::$partyCodeByConnectionId = array_filter(self::$partyCodeByConnectionId, fn (string $connected): bool => $connected !== $code);
        unset(self::$lastTouch[$code]);
        Cache::forget(EncoreConnection::seenKey($code));
    }

    /**
     * Runs inside the Reverb process: parses only the channel and event name, and leaves all other work to the queued job.
     */
    public function handle(MessageReceived $event): void
    {
        $frame = json_decode($event->message, true);
        if (! is_array($frame)) {
            return;
        }

        if (self::$partyCodeByConnectionId !== []) {
            $this->touchEncoreConnection($event->connection->id());
        }

        $name = $frame['event'] ?? null;
        $channel = $frame['channel'] ?? null;
        if ($name === 'pusher:subscribe') {
            $this->requestSnapshotOnEncoreSubscribe($event->connection, $frame['data'] ?? null);

            return;
        }

        if (! is_string($name) || ! is_string($channel) || ! str_starts_with($name, 'client-')) {
            return;
        }

        if (! $this->isSubscribed($event->connection, $channel)) {
            Log::debug('Dropped client event from a connection not subscribed to the channel', [
                'connection' => $event->connection->id(),
                'channel' => $channel,
            ]);

            return;
        }

        if (! $this->senderMayPush($event->connection, $channel)) {
            Log::debug('Dropped client event from a user who no longer holds the player ability', [
                'connection' => $event->connection->id(),
                'channel' => $channel,
            ]);

            return;
        }

        if (app(PushedStateRouter::class)->route($channel) === null) {
            Log::debug('Dropped client event on a channel no playback mapper owns', [
                'connection' => $event->connection->id(),
                'channel' => $channel,
            ]);

            return;
        }

        if ($this->exceedsFrameLimit($event->connection->id())) {
            Log::debug('Dropped client event from a connection over the frame limit', [
                'connection' => $event->connection->id(),
                'channel' => $channel,
            ]);

            return;
        }

        ApplyPushedPlaybackState::dispatch($channel, $name, $frame['data'] ?? null);
    }

    private function senderMayPush(Connection $connection, string $channel): bool
    {
        if (! str_starts_with($channel, self::WEBPLAYER_PREFIX)) {
            return true;
        }

        $userId = Cache::get(self::grantKey($connection->id(), $channel));
        $user = is_int($userId) ? User::query()->find($userId) : null;
        $party = Party::query()->where('code', substr($channel, strlen(self::WEBPLAYER_PREFIX)))->first();

        return $user !== null && $party !== null && Gate::forUser($user)->allows('player', $party);
    }

    private function exceedsFrameLimit(string $connectionId): bool
    {
        $now = now()->getTimestamp();
        if (count(self::$frameWindows) > 1000) {
            self::$frameWindows = array_filter(self::$frameWindows, fn (array $window): bool => $now - $window[0] < self::FRAME_WINDOW_SECONDS);
        }

        [$start, $count] = self::$frameWindows[$connectionId] ?? [$now, 0];
        if ($now - $start >= self::FRAME_WINDOW_SECONDS) {
            [$start, $count] = [$now, 0];
        }

        self::$frameWindows[$connectionId] = [$start, $count + 1];

        return $count >= self::FRAME_LIMIT;
    }

    /**
     * Reverb raises MessageReceived even for client events it refuses, so membership is checked here.
     */
    private function isSubscribed(Connection $connection, string $channel): bool
    {
        return app(ChannelManager::class)->for($connection->app())->find($channel)?->subscribed($connection) ?? false;
    }

    /**
     * Reverb dispatches MessageReceived before it authorises a subscription, so the Pusher signature is checked here too.
     */
    private function requestSnapshotOnEncoreSubscribe(Connection $connection, mixed $data): void
    {
        $data = is_string($data) ? json_decode($data, true) : $data;
        $channel = is_array($data) ? ($data['channel'] ?? null) : null;
        $auth = is_array($data) ? ($data['auth'] ?? null) : null;
        $prefix = self::ENCORE_PREFIX;

        if (! is_string($channel) || ! is_string($auth) || ! str_starts_with($channel, $prefix) || strlen($channel) === strlen($prefix)) {
            return;
        }

        $expected = hash_hmac('sha256', "{$connection->id()}:{$channel}", $connection->app()->secret());
        if (hash_equals($expected, Str::after($auth, ':'))) {
            $code = substr($channel, strlen($prefix));
            self::$partyCodeByConnectionId[$connection->id()] = $code;
            $this->touch($code);
            RequestEncoreState::dispatch($code);
        }
    }

    private function touchEncoreConnection(string $connectionId): void
    {
        $code = self::$partyCodeByConnectionId[$connectionId] ?? null;
        if ($code !== null) {
            $this->touch($code);
        }
    }

    private function touch(string $code): void
    {
        $now = now()->getTimestamp();
        if ($now - (self::$lastTouch[$code] ?? 0) < self::TOUCH_THROTTLE_SECONDS) {
            return;
        }

        self::$lastTouch[$code] = $now;
        Cache::put(EncoreConnection::seenKey($code), $now, EncoreConnection::seenSeconds());
    }
}
