<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Distributed tracing entry point.
 *
 * Creates and manages spans within a trace context. Each tracer
 * maintains the current active span for automatic parent-child linking.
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
