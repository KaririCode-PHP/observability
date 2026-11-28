<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Metric instrument type following OpenMetrics / Prometheus conventions.
 */
enum MetricType
{
    /** Monotonically increasing value (e.g. total requests). */
    case Counter;

    /** Point-in-time value that can go up or down (e.g. active connections). */
    case Gauge;

    /** Distribution of values across configurable buckets (e.g. latency). */
    case Histogram;

    /** Pre-computed quantiles over a sliding window (e.g. p99 latency). */
    case Summary;
}
