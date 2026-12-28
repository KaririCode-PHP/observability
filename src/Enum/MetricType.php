<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * The four metric instruments, as OpenMetrics and Prometheus name them:
 * counter, gauge, histogram, summary.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Enum\MetricType;
 * use KaririCode\Observability\ValueObject\MetricPoint;
 *
 * $point = MetricPoint::counter('orders_total', 1.0, clock: new FrozenClock());
 *
 * assert($point->type === MetricType::Counter);
 * ```
 *
 * References: OpenMetrics 1.0 (metric types); SPEC-001 §6.
 *
 * @api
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
