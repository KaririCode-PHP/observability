<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\Tracer;

/**
 * Answers the W3C `traceparent` of the span active now, so another package
 * can stamp its own records with the trace without depending on this one:
 * the string is the protocol both sides already speak. kariricode/logging
 * parses it with TraceContext::fromTraceparent() in the provider of its
 * TraceContextProcessor, and the application's logs carry the trace and
 * span of the request.
 *
 * Preconditions: none; with no active span the answer is null.
 *
 * Thread-safety: reads the tracer's active span, which follows the
 * request's context storage (one per fiber or coroutine where the runtime
 * provides one).
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Integration\CurrentTraceparent;
 *
 * $tracer = new Tracer();
 * $traceparent = new CurrentTraceparent($tracer);
 * assert($traceparent() === null);
 *
 * $span = $tracer->startSpan('GET /orders');
 *
 * assert($traceparent() === "00-{$span->traceId}-{$span->spanId}-01");
 * ```
 *
 * References: ADR-002, ADR-023; W3C Trace Context, section 3.2
 * (https://www.w3.org/TR/trace-context/#traceparent-header).
 *
 * @api
 */
final readonly class CurrentTraceparent
{
    public function __construct(
        private Tracer $tracer,
    ) {}

    public function __invoke(): ?string
    {
        return $this->tracer->activeSpan()?->spanContext->toTraceparent();
    }
}
