<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics;

use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\Metric\Gauge;
use KaririCode\Observability\Core\Metrics\Metric\Histogram;

/**
 * Point-in-time copy of every series a MetricCollector holds, keyed by
 * series identity (name plus canonical labels).
 *
 * Replaces the array shape `collect()` used to return (Spec V4.3.3 §18).
 * The instruments are clones, so a scrape renders consistent values even
 * while requests keep recording.
 *
 * Preconditions: none.
 *
 * Thread-safety: the snapshot holds its own clones; changing them does not
 * touch the registry.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * $registry = new MetricRegistry();
 * $registry->increment('orders_total');
 *
 * $snapshot = $registry->collect();
 * $registry->increment('orders_total');
 *
 * assert($snapshot->counters['orders_total']->value() === 1.0);   // a copy, not a live view
 * ```
 *
 * References: ADR-016.
 *
 * @api
 */
final readonly class MetricSnapshot
{
    /**
     * @param array<string, Counter> $counters
     * @param array<string, Gauge> $gauges
     * @param array<string, Histogram> $histograms
     */
    public function __construct(
        public array $counters = [],
        public array $gauges = [],
        public array $histograms = [],
    ) {}
}
