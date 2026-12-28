<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\SpanStatus;

/**
 * Published when a span ends: final status, duration and sizes, for SLA
 * tracking, anomaly detection or span summaries on dashboards.
 *
 * Preconditions: built from an ended Span; the duration is in
 * milliseconds.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Enum\SpanKind;
 * use KaririCode\Observability\Enum\SpanStatus;
 * use KaririCode\Observability\Event\SpanEndedEvent;
 * use KaririCode\Observability\Integration\ObservabilityEventPublisher;
 *
 * $events = [];
 * $publisher = new ObservabilityEventPublisher(function (object $event) use (&$events): void {
 *     $events[] = $event;
 * });
 * $span = new Span(SpanContext::create(), 'charge', SpanKind::Client);
 * $span->setStatus(SpanStatus::Error);
 * $span->end();
 *
 * $publisher->onSpanEnded($span);
 *
 * assert($events[0] instanceof SpanEndedEvent && $events[0]->status === SpanStatus::Error);
 * ```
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
