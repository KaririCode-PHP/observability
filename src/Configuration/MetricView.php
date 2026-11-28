<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Metrics\AggregationTemporality;

/**
 * Declares how a metric should be aggregated and which labels to retain.
 *
 * Views allow operators to reduce cardinality, rename metrics, or
 * switch between cumulative and delta aggregation without changing
 * instrumentation code.
 */
final readonly class MetricView
{
    /** @param list<string>|null $allowedLabels Null = keep all; empty = drop all. */
    public function __construct(
        public string $namePattern,
        public ?string $renameTo = null,
        public ?string $description = null,
        public ?string $unit = null,
        public ?array $allowedLabels = null,
        public AggregationTemporality $temporality = AggregationTemporality::Cumulative,
    ) {}

    public function matches(string $metricName): bool
    {
        if ($this->namePattern === '*') {
            return true;
        }

        if (str_ends_with($this->namePattern, '.*')) {
            $prefix = substr($this->namePattern, 0, -1);
            return str_starts_with($metricName, $prefix);
        }

        return $this->namePattern === $metricName;
    }

    /**
     * @param array<string, string> $labels
     * @return array<string, string>
     */
    public function filterLabels(array $labels): array
    {
        if ($this->allowedLabels === null) {
            return $labels;
        }

        return array_intersect_key($labels, array_flip($this->allowedLabels));
    }
}
