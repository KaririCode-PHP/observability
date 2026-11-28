<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\MetricType;

/**
 * Emitted when a metric value is recorded.
 *
 * Listeners can use this for real-time alerting, adaptive rate
 * limiting, or forwarding metrics to streaming pipelines.
 */
final readonly class MetricRecordedEvent
{
    /**
     * @param array<string, string> $labels
     */
    public function __construct(
        public string $name,
        public MetricType $type,
        public float $value,
        public array $labels = [],
    ) {}
}
