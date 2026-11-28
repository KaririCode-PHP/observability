<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tracing;

use KaririCode\Observability\Contract\Span;

/**
 * The spans active in one execution context, innermost last.
 *
 * TracerImpl stores a new value in the ContextStorage on every start and
 * end, so concurrent requests on one process never share a stack (Spec
 * V4.3.3 §12). Spans that end out of order are removed wherever they sit.
 *
 * Example: `$storage->find(ActiveSpans::class)?->current()`.
 */
final readonly class ActiveSpans
{
    /** @param list<Span> $spans */
    public function __construct(
        public array $spans = [],
    ) {}

    public function with(Span $span): self
    {
        $spans = $this->spans;
        $spans[] = $span;

        return new self($spans);
    }

    public function without(Span $span): self
    {
        $last = count($this->spans) - 1;
        if ($last >= 0 && $this->spans[$last] === $span) {
            return new self(array_slice($this->spans, 0, $last)); // The usual case: the innermost span ends
        }

        return new self(array_values(array_filter($this->spans, static fn(Span $active): bool => $active !== $span)));
    }

    public function current(): ?Span
    {
        return $this->spans === [] ? null : $this->spans[count($this->spans) - 1];
    }
}
