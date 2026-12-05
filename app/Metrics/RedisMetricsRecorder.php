<?php

namespace App\Metrics;

use Prometheus\CollectorRegistry;

final readonly class RedisMetricsRecorder implements MetricsRecorder
{
    public function __construct(private CollectorRegistry $registry, private string $namespace) {}

    public function increment(string $name, string $help, array $labels = [], int $by = 1): void
    {
        $this->registry
            ->getOrRegisterCounter($this->namespace, $name, $help, array_keys($labels))
            ->incBy($by, array_values($labels));
    }

    public function observe(string $name, string $help, float $value, array $labels = [], array $buckets = []): void
    {
        $this->registry
            ->getOrRegisterHistogram($this->namespace, $name, $help, array_keys($labels), $buckets === [] ? null : $buckets)
            ->observe($value, array_values($labels));
    }
}
