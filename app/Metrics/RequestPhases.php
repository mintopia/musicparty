<?php

namespace App\Metrics;

/** Per-request time spent in app phases; scoped so it resets per Octane request. */
final class RequestPhases
{
    public const string LOCK_WAIT = 'lock_wait';

    public const string DB = 'db';

    public const string SERIALISATION = 'serialisation';

    public const string SEND = 'send';

    public const string OTHER = 'other';

    private float $lockWait = 0.0;

    private float $db = 0.0;

    private float $serialisation = 0.0;

    private ?float $serialisingSince = null;

    private float $dbAtSerialisingStart = 0.0;

    private ?float $handlerReturnedAt = null;

    public function addLockWait(float $seconds): void
    {
        $this->lockWait += $seconds;
    }

    public function addDb(float $seconds): void
    {
        $this->db += $seconds;
    }

    public function startSerialising(float $now): void
    {
        $this->serialisingSince ??= $now;
        $this->dbAtSerialisingStart = $this->db;
    }

    /** Queries run while serialising (lazy loads) count as DB, not serialisation. */
    public function stopSerialising(float $now): void
    {
        if ($this->serialisingSince === null) {
            return;
        }

        $this->serialisation += max(0.0, $now - $this->serialisingSince - ($this->db - $this->dbAtSerialisingStart));
        $this->serialisingSince = null;
    }

    public function handlerReturned(float $now): void
    {
        $this->handlerReturnedAt = $now;
    }

    /**
     * @return array<string, float> phase => seconds, with the remainder of $appSeconds as other
     */
    public function breakdown(float $appSeconds, float $now): array
    {
        $send = $this->handlerReturnedAt === null ? 0.0 : max(0.0, $now - $this->handlerReturnedAt);
        $phases = [
            self::LOCK_WAIT => $this->lockWait,
            self::DB => $this->db,
            self::SERIALISATION => $this->serialisation,
            self::SEND => $send,
        ];

        return $phases + [self::OTHER => max(0.0, $appSeconds - array_sum($phases))];
    }
}
