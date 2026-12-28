<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;

/**
 * Gives application code one object to log, count and trace with.
 *
 * Logs written inside a span carry its trace and span ids, through the
 * logger's context enrichment. Logging, metric and lifecycle calls swallow
 * any pillar failure, so observability never breaks the business flow;
 * span creation is delegated to the tracer as is.
 *
 * ARFA 1.3 P5 compliance: injecting this facade into any service
 * gives it full observability (traces + metrics + logs) through a
 * single constructor parameter.
 *
 * Preconditions: the three pillars share the provider's ContextStorage,
 * which is what correlates them.
 *
 * Thread-safety: stateless itself; shared by the fibers of a process.
 *
 * Side effects: the writes of the pillars; flush() and shutdown() export
 * what the tracer buffered.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\ObservabilityFacade;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger();
 * $logger->addHandler($handler);
 * $metrics = new MetricRegistry();
 * $observability = new ObservabilityFacade($logger, $metrics, new Tracer());
 *
 * $observability->increment('orders_total', labels: ['channel' => 'web']);
 * $observability->log(LogLevel::Info, 'Order placed');
 *
 * assert(isset($metrics->collect()->counters['orders_total{channel=web}']));
 * assert(count($handler->captured()) === 1);
 * ```
 *
 * References: ADR-001; ARFA 1.3 P5; GoF, Facade.
 *
 * @api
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
            $this->logger->log(level: $level, message: $message, context: $context);
        } catch (\Throwable) {
            // Observability must never break application flow
        }
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    #[\Override]
    public function increment(string $metric, float $value = 1.0, array $labels = []): void
    {
        try {
            $this->metrics->increment(name: $metric, value: $value, labels: $labels);
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function gauge(string $metric, float $value, array $labels = []): void
    {
        try {
            $this->metrics->gauge(name: $metric, value: $value, labels: $labels);
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function histogram(string $metric, float $value, array $labels = []): void
    {
        try {
            $this->metrics->histogram(name: $metric, value: $value, labels: $labels);
        } catch (\Throwable) {
        }
    }

    // ── Tracing ──────────────────────────────────────────────────────────

    #[\Override]
    public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, Span|SpanContext|null $parent = null): Span
    {
        return $this->tracer->startSpan(name: $name, kind: $kind, parent: $parent);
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
