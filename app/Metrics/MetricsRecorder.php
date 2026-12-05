<?php

namespace App\Metrics;

interface MetricsRecorder
{
    /**
     * @param  array<string, string>  $labels
     */
    public function increment(string $name, string $help, array $labels = [], int $by = 1): void;

    /**
     * @param  array<string, string>  $labels
     * @param  list<float>  $buckets
     */
    public function observe(string $name, string $help, float $value, array $labels = [], array $buckets = []): void;
}
