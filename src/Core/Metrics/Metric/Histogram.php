<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics\Metric;

use KaririCode\Observability\Core\Metrics\Exemplar;

/**
 * Distribution of observed values over fixed bucket boundaries, with their
 * count and sum.
 *
 * Buckets are cumulative, as Prometheus expects: an observation counts in
 * every bucket whose boundary is at least the value, and always in +Inf.
 * Each bucket keeps the latest exemplar for trace correlation.
 *
 * Preconditions: the boundaries are sorted ascending and in the unit of
 * the values observed.
 *
 * Thread-safety: mutable; owned by the registry, which hands out clones in
 * snapshots.
 *
 * Side effects: observe() changes the counts, the sum and the exemplars.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Metrics\Metric\Histogram;
 *
 * $latency = new Histogram('latency_seconds', boundaries: [0.05, 0.5]);
 *
 * $latency->observe(0.042);
 * $latency->observe(0.3);
 *
 * assert($latency->count() === 2);
 * assert($latency->buckets()['0.05'] === 1 && $latency->buckets()['0.5'] === 2);
 * ```
 *
 * References: OpenMetrics 1.0, histogram; ADR-010.
 *
 * @api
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
