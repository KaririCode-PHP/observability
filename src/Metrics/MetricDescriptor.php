<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics;

use KaririCode\Observability\Enum\MetricType;

/**
 * Declares a metric's identity, purpose, and unit before recording.
 *
 * Pre-registering descriptors enables HELP/TYPE lines in Prometheus
 * and unit display in Grafana dashboards without inline comments.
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
