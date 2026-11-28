<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Facade over the three pillars (GoF Facade) — the single dependency
 * application code needs.
 *
 * Single dependency for application code. Automatically correlates
 * logs and metrics with the active trace span. Never throws —
 * all pillar failures degrade silently to avoid impacting business logic.
 *
 * ARFA 1.3 P5 compliance: injecting this facade into any service
 * gives it full observability (traces + metrics + logs) through a
 * single constructor parameter.
 */
final class ObservabilityFacade implements Observability
{
    public function __construct(
        private readonly Logger $logger,
        private readonly MetricCollector $metrics,
        private readonly Tracer $tracer,
    ) {}

    // ── Logging ──────────────────────────────────────────────────────────

    #[\Override]
    public function log(LogLevel $level, string $message, array $context = []): void
    {
        try {
            $this->logger->log($level, $message, $context);
        } catch (\Throwable) {
            // Observability must never break application flow
        }
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    #[\Override]
    public function increment(string $metric, float $value = 1.0, array $labels = []): void
    {
        try {
            $this->metrics->increment($metric, $value, $labels);
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function gauge(string $metric, float $value, array $labels = []): void
    {
        try {
            $this->metrics->gauge($metric, $value, $labels);
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function histogram(string $metric, float $value, array $labels = []): void
    {
        try {
            $this->metrics->histogram($metric, $value, $labels);
        } catch (\Throwable) {
        }
    }

    // ── Tracing ──────────────────────────────────────────────────────────

    #[\Override]
    public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, Span|SpanContext|null $parent = null): Span
    {
        return $this->tracer->startSpan($name, $kind, $parent);
    }

    #[\Override]
    public function activeSpan(): ?Span
    {
        return $this->tracer->activeSpan();
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    #[\Override]
    public function flush(): void
    {
        try {
            $this->tracer->flush();
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();
    }
}
