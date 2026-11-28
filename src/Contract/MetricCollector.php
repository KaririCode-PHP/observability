<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Metrics\MetricSnapshot;

/**
 * Metric collection interface for the four metric types.
 *
 * Counters are monotonically increasing, gauges can go up or down,
 * histograms track distributions, summaries compute quantiles.
 * Thread-safe implementations must use atomic operations.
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
