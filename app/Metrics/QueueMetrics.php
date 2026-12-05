<?php

namespace App\Metrics;

use App\Services\Dashboard\SystemHealth;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\Facades\Cache;
use Laravel\Horizon\Contracts\WorkloadRepository;

final class QueueMetrics
{
    private const array BUCKETS = [0.01, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10, 30, 60];

    /** @var array<int, int> hrtime start per in-flight job, keyed by spl_object_id */
    private array $startedAt = [];

    public function __construct(private readonly MetricsRecorder $metrics) {}

    public function started(JobProcessing $event): void
    {
        $this->startedAt[spl_object_id($event->job)] = hrtime(true);
    }

    public function processed(JobProcessed $event): void
    {
        $this->finish($event->job, 'processed');
    }

    public function failed(JobFailed $event): void
    {
        $this->finish($event->job, 'failed');
    }

    public function released(JobReleasedAfterException $event): void
    {
        $this->finish($event->job, 'released');
    }

    /**
     * @return list<array{int, list<string>}>
     */
    public static function waitSamples(): array
    {
        /** @var list<array{name: string, wait: int|float}> $workload */
        $workload = app(WorkloadRepository::class)->get();

        return array_map(
            fn (array $queue): array => [(int) $queue['wait'], [$queue['name']]],
            $workload,
        );
    }

    /**
     * Empty until the scheduler has reported in, so the series is absent rather than a misleading zero.
     *
     * @return list<array{int, list<string>}>
     */
    public static function schedulerHeartbeatSamples(): array
    {
        $beat = Cache::get(SystemHealth::SCHEDULER_HEARTBEAT_KEY);

        return is_numeric($beat) ? [[max(0, now()->getTimestamp() - (int) $beat), []]] : [];
    }

    private function finish(Job $job, string $result): void
    {
        $labels = ['job' => self::shortName($job), 'queue' => $job->getQueue()];

        $this->metrics->increment('jobs_total', 'Queue job attempts by outcome.', $labels + ['result' => $result]);

        $startedAt = $this->startedAt[spl_object_id($job)] ?? null;
        unset($this->startedAt[spl_object_id($job)]);

        if ($startedAt !== null) {
            $this->metrics->observe(
                'job_duration_seconds',
                'Queue job attempt duration.',
                (hrtime(true) - $startedAt) / 1e9,
                $labels,
                self::BUCKETS,
            );
        }
    }

    private static function shortName(Job $job): string
    {
        return class_basename(explode('@', $job->resolveName())[0]);
    }
}
