<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics\Metric;

use KaririCode\Observability\Metrics\Exemplar;

/**
 * Histogram tracking value distribution across configurable buckets.
 *
 * Each observe() call increments the appropriate bucket counter,
 * the total sum, and the observation count. Prometheus-compatible
 * cumulative buckets: each bucket includes all values ≤ boundary.
 * Supports OpenMetrics exemplars per bucket for trace correlation.
 */
final class Histogram
{
    /** @var array<int|string, int> Boundary keys: PHP turns integer-like strings ("5") into ints */
    private array $buckets = [];

    /** @var array<int|string, ?Exemplar> */
    private array $bucketExemplars = [];

    private int $count = 0;
    private float $sum = 0.0;

    /**
     * @param array<string, string> $labels
     * @param list<float> $boundaries Sorted ascending bucket boundaries.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $labels = [],
        private readonly array $boundaries = [],
    ) {
        foreach ($this->boundaries as $boundary) {
            $key = (string) $boundary;
            $this->buckets[$key] = 0;
            $this->bucketExemplars[$key] = null;
        }
        $this->buckets['+Inf'] = 0;
        $this->bucketExemplars['+Inf'] = null;
    }

    public function observe(float $value, ?Exemplar $exemplar = null): void
    {
        $this->sum += $value;
        $this->count++;

        foreach ($this->boundaries as $boundary) {
            if ($value <= $boundary) {
                $key = (string) $boundary;
                $this->buckets[$key]++;
                if ($exemplar !== null) {
                    $this->bucketExemplars[$key] = $exemplar;
                }
            }
        }
        $this->buckets['+Inf']++;
        if ($exemplar !== null) {
            $this->bucketExemplars['+Inf'] = $exemplar;
        }
    }

    public function count(): int
    {
        return $this->count;
    }

    public function sum(): float
    {
        return $this->sum;
    }

    /** @return array<int|string, int> */
    public function buckets(): array
    {
        return $this->buckets;
    }

    /** @return array<int|string, ?Exemplar> */
    public function bucketExemplars(): array
    {
        return $this->bucketExemplars;
    }
}
