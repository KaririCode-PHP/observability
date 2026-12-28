<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;

/**
 * One dependency for the three pillars: logs, metrics and traces,
 * correlated through the trace context they share.
 *
 * ARFA 1.3 P5 (continuous observability) asks every operation for a trace
 * and metrics; this interface makes that a single constructor argument.
 * A log written inside a span carries its trace and span ids.
 *
 * Preconditions: flush() and shutdown() are called by the host at the end
 * of a request or worker, not by application code in the middle of one.
 *
 * Thread-safety: shared by the fibers of a process; the active span is
 * tracked per fiber through the context storage.
 *
 * Side effects: the writes of the underlying logger, collector and tracer;
 * flush() and shutdown() send what is buffered.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\ObservabilityFacade;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $metrics = new MetricRegistry();
 * $observability = new ObservabilityFacade(new StructuredLogger(), $metrics, new Tracer());
 *
 * $span = $observability->startSpan('checkout', SpanKind::Server);
 * $observability->increment('checkout_total');
 * assert($observability->activeSpan() === $span);
 * $span->end();
 *
 * assert($observability->activeSpan() === null);
 * assert($metrics->collect()->counters['checkout_total']->value() === 1.0);
 * ```
 *
 * References: ADR-001, ADR-012; ARFA 1.3 P5; SPEC-001 §2.
 *
 * @api
 */
interface Observability
{
    // ── Logging ──────────────────────────────────────────────────────────
    /** @param array<string, mixed> $context */
    public function log(LogLevel $level, string $message, array $context = []): void;

    // ── Metrics ──────────────────────────────────────────────────────────
    /** @param array<string, string> $labels */
    public function increment(string $metric, float $value = 1.0, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function gauge(string $metric, float $value, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function histogram(string $metric, float $value, array $labels = []): void;

    // ── Tracing ──────────────────────────────────────────────────────────
    public function startSpan(
        string $name,
        SpanKind $kind = SpanKind::Internal,
        Span|SpanContext|null $parent = null,
    ): Span;

    public function activeSpan(): ?Span;

    // ── Lifecycle ────────────────────────────────────────────────────────
    public function flush(): void;

    public function shutdown(): void;
}
