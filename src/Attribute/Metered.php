<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

/**
 * Marks a method for automatic metric collection.
 *
 * Instruments method invocations with:
 * - Counter: incremented on every call (+ error counter on exception)
 * - Histogram: execution duration in milliseconds
 *
 * Ecosystem integration points:
 * - ServiceInstrumentor: Reads via reflection, wraps callables
 * - MetricsProcessor: ProcessorPipeline 'observability' context
 * - ClassDiscovery: Auto-discovered via AttributeDiscovery scan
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
