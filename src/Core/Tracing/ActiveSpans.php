<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Contract\Span as SpanContract;

/**
 * The spans active in one execution context, innermost last.
 *
 * Tracer stores a new value in the ContextStorage on every start and
 * end, so concurrent requests on one process never share a stack (Spec
 * V4.3.3 §12). Spans that end out of order are removed wherever they sit.
 *
 * Preconditions: none; without() ignores a span that is not in the stack.
 *
 * Thread-safety: immutable; with() and without() return new values.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Tracing\ActiveSpans;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $storage = new FiberContextStorage();
 * $span = (new Tracer(contextStorage: $storage))->startSpan('import-orders');
 *
 * assert($storage->find(ActiveSpans::class)?->current() === $span);
 * $span->end();
 * assert($storage->find(ActiveSpans::class)?->current() === null);
 * ```
 *
 * References: ADR-012.
 *
 * @api
 */
final readonly class ActiveSpans
{
    /** @param list<SpanContract> $spans */
    public function __construct(
        public array $spans = [],
    ) {}

    public function with(SpanContract $span): self
    {
        $spans = $this->spans;
        $spans[] = $span;

        return new self($spans);
    }

    public function without(SpanContract $span): self
    {
        $last = count($this->spans) - 1;
        if ($last >= 0 && $this->spans[$last] === $span) {
            return new self(array_slice(array: $this->spans, offset: 0, length: $last)); // The usual case: the innermost span ends
        }

        return new self(array_values(array_filter($this->spans, static fn(SpanContract $active): bool => $active !== $span)));
    }

    public function current(): ?SpanContract
    {
        return $this->spans === [] ? null : $this->spans[count($this->spans) - 1];
    }
}
