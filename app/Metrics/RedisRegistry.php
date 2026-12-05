<?php

namespace App\Metrics;

use Prometheus\CollectorRegistry;

/** Redis-backed registry for counters and histograms; a distinct type so it never replaces the in-memory gauge registry. */
final class RedisRegistry extends CollectorRegistry {}
