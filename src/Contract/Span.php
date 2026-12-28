<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Handle of one unit of work in a trace, from start to end, with its
 * attributes, events and status.
 *
 * A span is created by Tracer::startSpan() and ended explicitly; spans form
 * a parent-child tree within a trace. Identity is exposed as read-only
 * interface properties (trace id, span id, parent, name, kind, context).
 *
 * Preconditions: end() is called once; calls after end() are ignored, and
 * attribute values are scalars.
 *
 * Thread-safety: a span belongs to the fiber that started it; ending it
 * from another fiber is allowed but not ordered with that fiber's writes.
 *
 * Side effects: end() hands the span to the span processor, which may
 * export it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\SpanKind;
 * use KaririCode\Observability\Enum\SpanStatus;
 *
 * $span = (new Tracer())->startSpan('charge-card', SpanKind::Client);
 * $span->setAttribute('payment.provider', 'acme')->setStatus(SpanStatus::Ok);
 * assert($span->isRecording());
 *
 * $span->end();
 * assert(!$span->isRecording() && $span->durationNanoseconds() >= 0);
 * ```
 *
 * References: ADR-009, ADR-011; OpenTelemetry trace API; SPEC-001 §5.
 *
 * @api
 */
interface Span
{
    public string $traceId { get; }

    public string $spanId { get; }

    public ?string $parentSpanId { get; }

    public string $name { get; }

    public SpanKind $kind { get; }

    /** Identity carried across process boundaries by propagators. */
    public SpanContext $spanContext { get; }

    public function setAttribute(string $key, string|int|float|bool $value): self;

    /** @param array<string, string|int|float|bool> $attributes */
    public function addEvent(string $name, array $attributes = []): self;

    public function recordException(\Throwable $exception): self;

    /**
     * Unset is ignored and Ok is final (OpenTelemetry Trace API); the
     * description is kept only for Error.
     */
    public function setStatus(SpanStatus $status, string $description = ''): self;

    public function end(): void;

    public function isRecording(): bool;

    public function durationNanoseconds(): int;
}
