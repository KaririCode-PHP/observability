<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics\Metric;

/**
 * A value that can go up and down: open connections, queue depth, memory.
 *
 * Preconditions: none.
 *
 * Thread-safety: mutable; owned by the registry, which hands out clones in
 * snapshots.
 *
 * Side effects: set(), increment() and decrement() change the value.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Metrics\Metric\Gauge;
 *
 * $connections = new Gauge('open_connections', 10.0);
 *
 * $connections->increment(5);
 * $connections->decrement(3);
 *
 * assert($connections->value() === 12.0);
 * ```
 *
 * References: OpenMetrics 1.0, gauge.
 *
 * @api
 */
final class Gauge
{
    /** @param array<string, string> $labels */
    public function __construct(
        public readonly string $name,
        private float $value,
        public readonly array $labels = [],
    ) {}

    public function set(float $value): void
    {
        $this->value = $value;
    }

    public function increment(float $delta = 1.0): void
    {
        $this->value += $delta;
    }

    public function decrement(float $delta = 1.0): void
    {
        $this->value -= $delta;
    }

    public function value(): float
    {
        return $this->value;
    }
}
