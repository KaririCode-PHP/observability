<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

/**
 * Marks a method for metrics: `{name}_total` on every call,
 * `{name}_errors_total` when it throws and `{name}_duration_ms` as a
 * histogram, each with the attribute's static labels.
 *
 * The buckets argument is accepted but not applied yet:
 * MetricCollector::histogram() takes no boundaries, so the registry's
 * default buckets are used.
 *
 * Preconditions: the metric name and labels are valid for the collector;
 * labels are static, so per-call values never reach a label (cardinality).
 *
 * Thread-safety: an attribute; immutable.
 *
 * Side effects: none by itself; ServiceInstrumentor reads it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * final class Shop
 * {
 *     #[Metered(metricName: 'orders_place', labels: ['channel' => 'web'])]
 *     public function place(): void {}
 * }
 *
 * $metrics = new MetricRegistry();
 * (new ServiceInstrumentor(metrics: $metrics))->createProxy(new Shop())->place();
 *
 * $snapshot = $metrics->collect();
 * assert(isset($snapshot->counters['orders_place_total{channel=web}']));
 * assert(isset($snapshot->histograms['orders_place_duration_ms{channel=web}']));
 * ```
 *
 * References: ADR-004; SPEC-001 §10.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Metered
{
    /**
     * @param ?string $metricName     Base metric name (defaults to class.method snake_case)
     * @param bool $recordDuration    Record execution time as histogram
     * @param bool $recordErrors      Increment error counter on exception
     * @param array<string, string> $labels Static labels added to every metric
     * @param list<float> $buckets    Histogram bucket boundaries (empty = registry defaults)
     */
    public function __construct(
        public ?string $metricName = null,
        public bool $recordDuration = true,
        public bool $recordErrors = true,
        public array $labels = [],
        public array $buckets = [],
    ) {}
}
