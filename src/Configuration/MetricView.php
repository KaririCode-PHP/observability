<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Core\Metrics\AggregationTemporality;

/**
 * Declares, for the metrics whose name matches, which labels are kept, so
 * an operator can cut cardinality without touching instrumentation.
 *
 * `*` matches every metric, `prefix.*` every name that starts with
 * `prefix.`, anything else one exact name. MetricRegistry applies the
 * label filter of every matching view before it picks the series. The
 * rename, description, unit and temporality fields are declared for the
 * OpenTelemetry view model and have no effect: the registry keeps the
 * instrument's name, and no exporter applies Delta.
 *
 * Preconditions: allowedLabels lists label names; null keeps every label.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\MetricView;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * $registry = new MetricRegistry();
 * $registry->addView(new MetricView('http.*', allowedLabels: ['method']));
 * $registry->increment('http.requests', labels: ['method' => 'GET', 'user_id' => '981']);
 *
 * assert(array_keys($registry->collect()->counters) === ['http.requests{method=GET}']);
 * ```
 *
 * References: OpenTelemetry metrics SDK, views; ADR-010.
 *
 * @api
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
            $prefix = substr(string: $this->namePattern, offset: 0, length: -1);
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
