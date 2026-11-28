<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\SpanStatus;

/**
 * Published when a span ends: final status, duration and sizes, for SLA
 * tracking, anomaly detection or span summaries on dashboards.
 */
final readonly class SpanEndedEvent
{
    public function __construct(
        public string $traceId,
        public string $spanId,
        public string $name,
        public SpanStatus $status,
        public float $durationMs,
        public int $attributeCount,
        public int $eventCount,
    ) {}
}
