<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Event\ExportCompletedEvent;
use KaririCode\Observability\Event\MetricRecordedEvent;
use KaririCode\Observability\Event\SpanEndedEvent;
use KaririCode\Observability\Event\SpanStartedEvent;
use KaririCode\Observability\Tracing\SpanImpl;

/**
 * Publishes observability lifecycle events through the ecosystem's
 * EventDispatcher, enabling external systems to react to traces
 * and metrics without coupling to the observability internals.
 *
 * ## Use Cases
 *
 * - Real-time alerting on span errors via event listeners
 * - Adaptive rate limiting based on MetricRecordedEvent frequency
 * - Audit logging of all trace starts/ends
 * - Custom dashboards reacting to export completions
 *
 * ## Ecosystem Integration
 *
 * ```php
 * use KaririCode\EventDispatcher\EventDispatcher;
 *
 * $eventDispatcher = new EventDispatcher();
 * $publisher = new ObservabilityEventPublisher($eventDispatcher->dispatch(...));
 *
 * $eventDispatcher->addListener(SpanEndedEvent::class, function (SpanEndedEvent $event) {
 *     if ($event->status === SpanStatus::Error) {
 *         $alertService->trigger("Span {$event->name} failed");
 *     }
 * });
 * ```
 *
 * The dispatch callable accepts any object (PSR-14 style). This class
 * is decoupled from the concrete EventDispatcher — it works with any
 * callable that dispatches event objects.
 */
final class ObservabilityEventPublisher
{
    /** @var \Closure(object): mixed */
    private readonly \Closure $dispatch;

    /** @param callable(object): void $dispatch PSR-14 style dispatcher */
    public function __construct(callable $dispatch)
    {
        $this->dispatch = $dispatch(...);
    }

    public function onSpanStarted(Span $span): void
    {
        ($this->dispatch)(new SpanStartedEvent($span->traceId, $span->spanId, $span->name, $span->kind, $span->parentSpanId));
    }

    public function onSpanEnded(SpanImpl $span): void
    {
        ($this->dispatch)(new SpanEndedEvent(
            $span->traceId,
            $span->spanId,
            $span->name,
            $span->status,
            (float) $span->durationNanoseconds() / 1e6,
            count($span->attributes),
            count($span->events),
        ));
    }

    /** @param array<string, string> $labels */
    public function onMetricRecorded(
        string $name,
        MetricType $type,
        float $value,
        array $labels = [],
    ): void {
        ($this->dispatch)(new MetricRecordedEvent($name, $type, $value, $labels));
    }

    public function onExportCompleted(
        string $exporterClass,
        int $itemCount,
        bool $success,
        float $durationMs = 0.0,
    ): void {
        ($this->dispatch)(new ExportCompletedEvent($exporterClass, $itemCount, $success, $durationMs));
    }
}
