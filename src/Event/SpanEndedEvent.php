<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\SpanStatus;

/**
 * Published when a span ends: final status, duration and sizes, for SLA
 * tracking, anomaly detection or span summaries on dashboards.
 *
 * Preconditions: built from an ended SpanImpl; the duration is in
 * milliseconds.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `$event->status === SpanStatus::Error && $alerts->spanFailed($event->name);`
 *
 * References: ADR-007, ADR-009; PSR-14.
 *
 * @api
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
