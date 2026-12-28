<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;

/**
 * Carries the current trace across a boundary that only moves strings:
 * queue envelopes, messages, outgoing calls.
 *
 * capture() turns the CurrentContext into headers; restore() stores the
 * parent found in such headers as SpanContext, where the next root span
 * picks it up. The method names match kariricode/queue's ContextPropagator
 * (Queue ADR-016), so an adapter there only delegates.
 *
 * Preconditions: restore() receives untrusted headers and ignores what it
 * cannot parse.
 *
 * Thread-safety: immutable; the state it reads and writes lives in the
 * ContextStorage of the current fiber.
 *
 * Side effects: restore() writes the SpanContext slot; capture() only reads.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Tracing\ContextCarrier;
 * use KaririCode\Observability\Core\Tracing\CurrentContext;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 *
 * $web = new FiberContextStorage();
 * $web->store(SpanContext::class, SpanContext::create());
 * $headers = (new ContextCarrier($web))->capture();   // travels with the queued job
 *
 * $worker = new FiberContextStorage();
 * (new ContextCarrier($worker))->restore($headers);
 *
 * assert(CurrentContext::of($worker)?->traceId === CurrentContext::of($web)?->traceId);
 * ```
 *
 * References: ADR-012, Queue ADR-016, W3C Trace Context.
 *
 * @api
 */
final readonly class ContextCarrier
{
    public function __construct(
        private ContextStorage $context,
        private Propagator $propagator = new W3CTraceContext(),
    ) {}

    /** @return array<string, string> */
    public function capture(): array
    {
        $current = CurrentContext::of($this->context);

        return $current === null ? [] : $this->propagator->inject($current);
    }

    /** @param array<string, string> $headers */
    public function restore(array $headers): void
    {
        $parent = $this->propagator->extract($headers);

        if ($parent !== null) {
            $this->context->store(SpanContext::class, $parent);
        }
    }
}
