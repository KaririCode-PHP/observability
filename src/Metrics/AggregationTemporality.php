<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics;

/**
 * Defines whether metric data points represent cumulative totals
 * or deltas since the last collection.
 *
 * Cumulative: each point is the running total (Prometheus default).
 * Delta: each point is the change since the last report (StatsD style).
 */
enum AggregationTemporality
{
    case Cumulative;
    case Delta;
}
