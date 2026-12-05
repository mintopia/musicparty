<?php

namespace App\Metrics;

use PHPUnit\Framework\Assert;

final class FakeMetricsRecorder implements MetricsRecorder
{
    /** @var list<array{name: string, labels: array<string, string>, by: int}> */
    private array $increments = [];

    /** @var list<array{name: string, labels: array<string, string>, value: float}> */
    private array $observations = [];

    public function increment(string $name, string $help, array $labels = [], int $by = 1): void
    {
        $this->increments[] = ['name' => $name, 'labels' => $labels, 'by' => $by];
    }

    public function observe(string $name, string $help, float $value, array $labels = [], array $buckets = []): void
    {
        $this->observations[] = ['name' => $name, 'labels' => $labels, 'value' => $value];
    }

    /**
     * @param  array<string, string>  $labels
     */
    public function incrementTotal(string $name, array $labels = []): int
    {
        return array_sum(array_column(
            array_filter($this->increments, fn (array $r): bool => $r['name'] === $name && $r['labels'] === $labels),
            'by',
        ));
    }

    /**
     * @param  array<string, string>  $labels
     */
    public function assertIncremented(string $name, array $labels = [], ?int $times = null): void
    {
        $total = $this->incrementTotal($name, $labels);

        Assert::assertGreaterThan(0, $total, "Counter [{$name}] was not incremented.");

        if ($times !== null) {
            Assert::assertSame($times, $total, "Counter [{$name}] total mismatch.");
        }
    }

    public function observationCount(string $name): int
    {
        return count(array_filter($this->observations, fn (array $r): bool => $r['name'] === $name));
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<float>
     */
    public function observedValues(string $name, array $labels = []): array
    {
        return array_values(array_column(
            array_filter($this->observations, fn (array $r): bool => $r['name'] === $name && $r['labels'] === $labels),
            'value',
        ));
    }

    public function assertNothingRecorded(): void
    {
        Assert::assertSame([], $this->increments);
        Assert::assertSame([], $this->observations);
    }

    /**
     * @param  array<string, string>  $labels
     */
    public function assertObserved(string $name, array $labels = []): void
    {
        $found = array_filter($this->observations, fn (array $r): bool => $r['name'] === $name && $r['labels'] === $labels);

        Assert::assertNotEmpty($found, "Histogram [{$name}] had no observations.");
    }
}
