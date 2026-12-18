<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\Metrics\MetricSnapshot;

/**
 * Reads gauges from callbacks each time the metrics are collected, as the
 * asynchronous gauges of OpenTelemetry do: a figure another component
 * keeps, such as the HandlerMetrics of kariricode/logging's
 * ObservabilityBridge or the depth of a queue, reaches the exporters
 * without that component knowing this package. Every other call goes to
 * the wrapped collector unchanged.
 *
 * Preconditions: each name follows the rule of MetricCollector; each
 * callback returns an int or a float and is cheap, since it runs on every
 * collect(), which a scrape or an export calls.
 *
 * Thread-safety: as the wrapped collector; the callbacks run in the caller
 * of collect().
 *
 * Side effects: collect() records one gauge per callback, then collects;
 * a callback that throws is skipped for that collection and counted in
 * $skippedReads, so one broken figure never stops the export of the
 * others.
 *
 * Example:
 *
 *     $metered = new ObservabilityBridge($fileHandler); // kariricode/logging
 *     $metrics = new ObservableGauges($registry, [
 *         'log_entries_total' => static fn(): int => $metered->snapshot()->entriesTotal,
 *         'log_entries_failed' => static fn(): int => $metered->snapshot()->entriesFailed,
 *     ]);
 *
 * References: ADR-023; OpenTelemetry Metrics API, Asynchronous Gauge
 * (https://opentelemetry.io/docs/specs/otel/metrics/api/#asynchronous-gauge).
 *
 * @api
 */
final class ObservableGauges implements MetricCollector
{
    public private(set) int $skippedReads = 0;

    /**
     * @param array<string, \Closure(): (int|float)> $gauges the name of each gauge and the callback that reads it
     * @param array<string, string>                  $labels the labels of every gauge read here
     */
    public function __construct(
        private readonly MetricCollector $collector,
        private readonly array $gauges,
        private readonly array $labels = [],
    ) {}

    /** @param array<string, string> $labels */
    #[\Override]
    public function increment(string $name, float $value = 1.0, array $labels = []): void
    {
        $this->collector->increment(name: $name, value: $value, labels: $labels);
    }

    /** @param array<string, string> $labels */
    #[\Override]
    public function gauge(string $name, float $value, array $labels = []): void
    {
        $this->collector->gauge(name: $name, value: $value, labels: $labels);
    }

    /** @param array<string, string> $labels */
    #[\Override]
    public function histogram(string $name, float $value, array $labels = []): void
    {
        $this->collector->histogram(name: $name, value: $value, labels: $labels);
    }

    /** @param array<string, string> $labels */
    #[\Override]
    public function summary(string $name, float $value, array $labels = []): void
    {
        $this->collector->summary(name: $name, value: $value, labels: $labels);
    }

    #[\Override]
    public function collect(): MetricSnapshot
    {
        foreach ($this->gauges as $name => $read) {
            try {
                $value = $read();
            } catch (\Throwable) {
                ++$this->skippedReads;

                continue;
            }

            $this->collector->gauge(name: $name, value: (float) $value, labels: $this->labels);
        }

        return $this->collector->collect();
    }

    #[\Override]
    public function reset(): void
    {
        $this->collector->reset();
    }
}
