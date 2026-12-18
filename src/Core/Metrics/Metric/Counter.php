<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics\Metric;

use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Exception\NegativeIncrementException;

/**
 * A value that only grows: requests served, errors raised.
 *
 * MetricRegistry rejects negative increments before they reach the counter
 * (NegativeIncrementException); a reset happens only through
 * MetricRegistry::reset(), as a process restart would. It keeps the latest
 * exemplar for trace-to-metric correlation.
 *
 * Preconditions: add() receives non-negative deltas; the registry checks
 * them, direct use does not.
 *
 * Thread-safety: mutable; owned by the registry, which hands out clones in
 * snapshots.
 *
 * Side effects: add() changes the value and the stored exemplar.
 *
 * Example: `$counter->add(1.0, Exemplar::fromContext($traceId, $spanId, 1.0));`
 *
 * References: OpenMetrics 1.0, counter; ADR-010.
 *
 * @api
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
