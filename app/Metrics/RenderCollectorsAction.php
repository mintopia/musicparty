<?php

namespace App\Metrics;

use Prometheus\CollectorRegistry;
use Prometheus\MetricFamilySamples;
use Prometheus\RenderTextFormat;
use Spatie\Prometheus\Actions\RenderCollectorsAction as SpatieRenderCollectorsAction;

final class RenderCollectorsAction extends SpatieRenderCollectorsAction
{
    public function __construct(CollectorRegistry $registry, private readonly RedisRegistry $redis)
    {
        parent::__construct($registry);
    }

    protected function renderRegistry(): string
    {
        // Gauges written to Redis by older releases are never exported; only scrape-time gauges are.
        $persisted = array_filter(
            $this->redis->getMetricFamilySamples(),
            fn (MetricFamilySamples $family): bool => $family->getType() !== 'gauge',
        );

        $families = [...$this->registry->getMetricFamilySamples(), ...$persisted];
        usort($families, fn (MetricFamilySamples $a, MetricFamilySamples $b): int => $a->getName() <=> $b->getName());

        return (new RenderTextFormat)->render($families);
    }
}
