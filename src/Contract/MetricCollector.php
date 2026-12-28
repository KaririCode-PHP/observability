<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Metrics\MetricSnapshot;

/**
 * Records the four metric kinds and hands out a typed snapshot for the
 * exporters.
 *
 * Counters only grow, gauges move both ways, histograms bucket a
 * distribution and summaries keep quantiles. A metric is identified by
 * its name and its label set; collect() returns a MetricSnapshot, never
 * an array (Spec V4.3.3 §18).
 *
 * Preconditions: names match [a-zA-Z_:][a-zA-Z0-9_:.]*; increment() takes
 * a non-negative value (a negative one throws NegativeIncrementException).
 *
 * Thread-safety: one collector per process, shared by its fibers; a
 * recording call completes before the next starts (no preemption inside
 * PHP code).
 *
 * Side effects: updates the in-memory series; reset() clears them all.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * $metrics = new MetricRegistry();
 * $metrics->increment('http_requests_total', labels: ['method' => 'GET']);
 * $metrics->histogram('http_request_duration_ms', 12.5);
 * $metrics->gauge('queue_depth', 7);
 *
 * $snapshot = $metrics->collect();
 * assert($snapshot->gauges['queue_depth']->value() === 7.0);
 * assert($snapshot->histograms['http_request_duration_ms']->count() === 1);
 * ```
 *
 * References: ADR-001, ADR-010, ADR-016; OpenMetrics 1.0; SPEC-001 §6.
 *
 * @api
 */
interface MetricCollector
{
    /** @param array<string, string> $labels */
    public function increment(string $name, float $value = 1.0, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function gauge(string $name, float $value, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function histogram(string $name, float $value, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function summary(string $name, float $value, array $labels = []): void;

    /** Point-in-time copy of every series, keyed by series identity (name + canonical labels). */
    public function collect(): MetricSnapshot;

    public function reset(): void;
}
