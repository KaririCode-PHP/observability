<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Contract\Span as SpanContract;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Span returned when the sampler drops a trace: every mutator is a no-op,
 * but the context stays valid (sampled flag cleared) so downstream services
 * receive the same "not sampled" decision. The onEnd callback lets the
 * tracer pop it from the active stack.
 *
 * Preconditions: none; end() may be called more than once, the callback
 * runs once.
 *
 * Thread-safety: holds no recorded state.
 *
 * Side effects: end() runs the onEnd callback, nothing else; nothing is
 * exported.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
 * use KaririCode\Observability\Core\Tracing\NoopSpan;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $tracer = new Tracer(options: new TracerOptions(sampler: new AlwaysOffSampler()));
 *
 * $span = $tracer->startSpan('health-check');
 * $span->setAttribute('ignored', true);
 *
 * assert($span instanceof NoopSpan && !$span->spanContext->isSampled());
 * $span->end();
 * assert($tracer->activeSpan() === null);
 * ```
 *
 * References: ADR-009, ADR-011; OpenTelemetry trace API (non-recording
 * span).
 *
 * @api
 */
final class NoopSpan implements SpanContract
{
    private bool $ended = false;

    /** @var ?\Closure(self): void */
    private ?\Closure $onEnd;

    /** @param ?\Closure(self): void $onEnd */
    public function __construct(
        public readonly SpanContext $spanContext,
        public readonly string $name,
        public readonly SpanKind $kind = SpanKind::Internal,
        ?\Closure $onEnd = null,
    ) {
        $this->onEnd = $onEnd;
    }

    public string $traceId {
        get => $this->spanContext->traceId;
    }

    public string $spanId {
        get => $this->spanContext->spanId;
    }

    public ?string $parentSpanId {
        get => $this->spanContext->parentSpanId;
    }

    #[\Override]
    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        return $this;
    }

    /** @param array<string, string|int|float|bool> $attributes */
    #[\Override]
    public function addEvent(string $name, array $attributes = []): self
    {
        return $this;
    }

    #[\Override]
    public function recordException(\Throwable $exception): self
    {
        return $this;
    }

    #[\Override]
    public function setStatus(SpanStatus $status, string $description = ''): self
    {
        return $this;
    }

    #[\Override]
    public function end(): void
    {
        if ($this->ended) {
            return;
        }

        $this->ended = true;
        $onEnd = $this->onEnd;
        $this->onEnd = null;

        if ($onEnd !== null) {
            $onEnd($this);
        }
    }

    #[\Override]
    public function isRecording(): bool
    {
        return false;
    }

    #[\Override]
    public function durationNanoseconds(): int
    {
        return 0;
    }
}
