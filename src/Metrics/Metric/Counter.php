<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics\Metric;

use KaririCode\Observability\Metrics\Exemplar;

/**
 * Monotonically increasing counter (e.g. total requests, errors).
 *
 * Once created, value only increases. Reset is only possible
 * via MetricRegistry::reset() (process restart semantics).
 * Supports OpenMetrics exemplars for trace-to-metric correlation.
 */
final class Counter
{
    private float $value = 0.0;
    private ?Exemplar $exemplar = null;

    /** @param array<string, string> $labels */
    public function __construct(
        public readonly string $name,
        public readonly array $labels = [],
    ) {}

    public function add(float $delta, ?Exemplar $exemplar = null): void
    {
        $this->value += $delta;

        if ($exemplar !== null) {
            $this->exemplar = $exemplar;
        }
    }

    public function value(): float
    {
        return $this->value;
    }

    public function exemplar(): ?Exemplar
    {
        return $this->exemplar;
    }
}
