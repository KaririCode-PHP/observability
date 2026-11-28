<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Lifecycle handle for a single unit of work within a trace.
 *
 * A span is created via Tracer::startSpan() and must be ended explicitly.
 * Between start and end, attributes and events can be recorded. Spans
 * form a parent-child tree within a trace.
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
