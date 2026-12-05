<?php

namespace App\Metrics;

use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Events\MessageSent;
use React\EventLoop\Loop;
use Throwable;

/**
 * Runs inside the Reverb event loop, so the hot path only bumps in-memory counts;
 * they reach Redis on a timer or when an event finds the interval elapsed.
 */
final class ReverbMetrics
{
    private const string OTHER = 'other';

    private const array PREFIXES = ['party', 'webplayer', 'encore', 'user'];

    private const array AUTH_PREFIXES = ['presence-', 'private-encrypted-', 'private-'];

    public const int FLUSH_SECONDS = 5;

    private const string HELP = 'Reverb frames by direction and channel prefix; never a Party code';

    /** @var array<string, array{direction: string, channel: string, count: int}> */
    private array $pending = [];

    private int $lastFlushAt;

    private bool $timerArmed = false;

    /**
     * A timer on React's global loop makes any other PHP process (tests, workers) run the loop forever at shutdown,
     * so only the Reverb server, whose loop is already running, flushes on a timer.
     */
    public function __construct(private readonly MetricsRecorder $metrics, private readonly bool $flushOnTimer = false)
    {
        $this->lastFlushAt = now()->getTimestamp();
    }

    public function flush(): void
    {
        $batch = $this->pending;
        $this->pending = [];
        $this->lastFlushAt = now()->getTimestamp();

        while (($row = array_shift($batch)) !== null) {
            try {
                $this->metrics->increment('reverb_messages_total', self::HELP, ['direction' => $row['direction'], 'channel' => $row['channel']], $row['count']);
            } catch (Throwable $e) {
                $this->restore([$row, ...array_values($batch)]);
                report($e);

                return;
            }
        }
    }

    public function handleReceived(MessageReceived $event): void
    {
        $this->record('received', $event->message);
    }

    public function handleSent(MessageSent $event): void
    {
        $this->record('sent', $event->message);
    }

    private function record(string $direction, string $message): void
    {
        $channel = self::channelPrefix($message);
        $key = "{$direction}|{$channel}";
        $this->pending[$key] ??= ['direction' => $direction, 'channel' => $channel, 'count' => 0];
        $this->pending[$key]['count']++;

        $this->armTimer();

        if (now()->getTimestamp() - $this->lastFlushAt >= self::FLUSH_SECONDS) {
            $this->flush();
        }
    }

    /**
     * @param  list<array{direction: string, channel: string, count: int}>  $rows
     */
    private function restore(array $rows): void
    {
        foreach ($rows as $row) {
            $key = "{$row['direction']}|{$row['channel']}";
            $this->pending[$key] ??= ['direction' => $row['direction'], 'channel' => $row['channel'], 'count' => 0];
            $this->pending[$key]['count'] += $row['count'];
        }
    }

    /** Flushes quiet periods too, which the per-event check cannot. */
    private function armTimer(): void
    {
        if ($this->timerArmed || ! $this->flushOnTimer) {
            return;
        }

        $this->timerArmed = true;
        Loop::addPeriodicTimer(self::FLUSH_SECONDS, fn () => $this->flush());
    }

    private static function channelPrefix(string $message): string
    {
        $frame = json_decode($message, true);
        if (! is_array($frame)) {
            return self::OTHER;
        }

        $channel = $frame['channel'] ?? null;
        if (! is_string($channel)) {
            $data = $frame['data'] ?? null;
            $data = is_string($data) ? json_decode($data, true) : $data;
            $channel = is_array($data) ? ($data['channel'] ?? null) : null;
        }

        if (! is_string($channel)) {
            return self::OTHER;
        }

        foreach (self::AUTH_PREFIXES as $authPrefix) {
            if (str_starts_with($channel, $authPrefix)) {
                $channel = substr($channel, strlen($authPrefix));
                break;
            }
        }

        $prefix = explode('.', $channel, 2)[0];

        return in_array($prefix, self::PREFIXES, true) ? $prefix : self::OTHER;
    }
}
