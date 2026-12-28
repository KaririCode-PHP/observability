<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics;

use KaririCode\Observability\Enum\MetricType;

/**
 * Declares a metric's name, kind, description and unit before anything is
 * recorded, so the exposition carries # HELP, # TYPE and, in OpenMetrics,
 * # UNIT lines.
 *
 * Preconditions: the unit is the suffix of the family name (for
 * `request_duration_seconds`, unit `seconds`); otherwise OpenMetrics omits
 * # UNIT, as the format requires.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\PrometheusExporter;
 * use KaririCode\Observability\Core\Metrics\MetricDescriptor;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Enum\MetricType;
 *
 * $metrics = new MetricRegistry();
 * $metrics->describe(
 *     new MetricDescriptor('http_requests', MetricType::Counter, 'HTTP requests served'),
 * );
 * $metrics->increment('http_requests');
 *
 * $text = (new PrometheusExporter($metrics))->render();
 *
 * assert(str_contains($text, '# HELP http_requests HTTP requests served'));
 * ```
 *
 * References: OpenMetrics 1.0 §4.1 (metric families); ADR-010.
 *
 * @api
 */
final readonly class MetricDescriptor
{
    public function __construct(
        public string $name,
        public MetricType $type,
        public string $description = '',
        public string $unit = '',
    ) {}
}
