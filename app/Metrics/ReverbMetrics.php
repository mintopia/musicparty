<?php

namespace App\Metrics;

use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Events\MessageSent;

/**
 * Runs inside the Reverb event loop: the only I/O allowed here is the Redis increment.
 */
final class ReverbMetrics
{
    private const string OTHER = 'other';

    private const array PREFIXES = ['party', 'webplayer', 'encore', 'user'];

    private const array AUTH_PREFIXES = ['presence-', 'private-encrypted-', 'private-'];

    public function __construct(private readonly MetricsRecorder $metrics) {}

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
        $this->metrics->increment(
            'reverb_messages_total',
            'Reverb frames by direction and channel prefix; never a Party code',
            ['direction' => $direction, 'channel' => self::channelPrefix($message)],
        );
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
