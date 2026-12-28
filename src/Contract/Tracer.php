<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;

/**
 * Starts spans and keeps track of the active one, so that a new span
 * links to its parent without the caller passing it.
 *
 * The active span lives in the context storage per fiber (ADR-012): two
 * fibers of one worker never become each other's parents.
 *
 * Preconditions: flush() is called by the host at the end of a request or
 * worker.
 *
 * Thread-safety: shared by the fibers of a process.
 *
 * Side effects: starting a span consults the sampler and the id
 * generator; flush() exports the spans the processor buffered.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Tracer as SdkTracer;
 *
 * $tracer = new SdkTracer();
 * $parent = $tracer->startSpan('load-profile');
 * try {
 *     $child = $tracer->startSpan('query');
 *     $child->end();
 * } finally {
 *     $parent->end();
 * }
 *
 * assert($child->parentSpanId === $parent->spanId && $tracer->activeSpan() === null);
 * ```
 *
 * References: ADR-002, ADR-012; OpenTelemetry trace API; SPEC-001 §5.
 *
 * @api
 */
interface Tracer
{
    public function startSpan(
        string $name,
        SpanKind $kind = SpanKind::Internal,
        Span|SpanContext|null $parent = null,
    ): Span;

    public function activeSpan(): ?Span;

    public function flush(): void;
}
