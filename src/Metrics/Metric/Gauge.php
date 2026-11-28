<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics\Metric;

/**
 * Point-in-time value that can increase or decrease (e.g. active connections, memory usage).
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
