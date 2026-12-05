<?php

namespace App\Metrics;

final class NullMetricsRecorder implements MetricsRecorder
{
    public function increment(string $name, string $help, array $labels = [], int $by = 1): void {}

    public function observe(string $name, string $help, float $value, array $labels = [], array $buckets = []): void {}
}
