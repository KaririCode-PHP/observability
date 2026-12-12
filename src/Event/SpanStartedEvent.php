<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\SpanKind;

/**
 * Published when a span starts, with its identity and kind, for listeners
 * that correlate other records with it or start timers of their own.
 *
 * It carries the span's ids, not the span: a listener cannot change the
 * span through it.
 *
 * Preconditions: the ids are valid W3C ids, as the tracer generated them.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `$publisher->onSpanStarted($span);   // dispatches a SpanStartedEvent`
 *
 * References: ADR-007, ADR-011; PSR-14.
 *
 * @api
 */
final readonly class SpanStartedEvent
{
    public function __construct(
        public string $traceId,
        public string $spanId,
        public string $name,
        public SpanKind $kind,
        public ?string $parentSpanId = null,
    ) {}
}
