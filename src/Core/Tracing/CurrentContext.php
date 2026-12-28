<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Contract\Context\ContextStorage;

/**
 * The trace context that is current in an execution context: the innermost
 * active span, or else a remote parent a propagator restored.
 *
 * Log enrichment and outgoing propagation both read it, so a log line and
 * the headers of a call made in the same place carry the same IDs.
 *
 * Preconditions: none; of() returns null outside any trace.
 *
 * Thread-safety: stateless; it reads the ContextStorage of the current
 * fiber.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Tracing\CurrentContext;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $storage = new FiberContextStorage();
 * assert(CurrentContext::of($storage) === null);
 *
 * $span = (new Tracer(contextStorage: $storage))->startSpan('checkout');
 *
 * assert(CurrentContext::of($storage)?->spanId === $span->spanId);
 * ```
 *
 * References: ADR-012.
 *
 * @api
 */
final class CurrentContext
{
    /** @phpstan-impure reads the mutable ContextStorage */
    public static function of(ContextStorage $storage): ?SpanContext
    {
        return $storage->find(ActiveSpans::class)?->current()->spanContext
            ?? $storage->find(SpanContext::class);
    }
}
