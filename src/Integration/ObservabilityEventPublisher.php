<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\Span as SpanContract;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Event\ExportCompletedEvent;
use KaririCode\Observability\Event\MetricRecordedEvent;
use KaririCode\Observability\Event\SpanEndedEvent;
use KaririCode\Observability\Event\SpanStartedEvent;

/**
 * Publishes observability lifecycle events (span started and ended, metric
 * recorded, export completed) through any PSR-14 style dispatcher, so
 * alerting, audits or dashboards react to them without touching the
 * observability internals.
 *
 * The dispatcher is a callable that takes an event object, which keeps
 * this class free of any concrete EventDispatcher.
 *
 * Preconditions: listeners return quickly; they run inside the call that
 * recorded the telemetry.
 *
 * Thread-safety: stateless.
 *
 * Side effects: one dispatch per hook, with whatever the listeners do.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Enum\SpanKind;
 * use KaririCode\Observability\Enum\SpanStatus;
 * use KaririCode\Observability\Event\SpanEndedEvent;
 * use KaririCode\Observability\Event\SpanStartedEvent;
 * use KaririCode\Observability\Integration\ObservabilityEventPublisher;
 *
 * $events = [];
 * $publisher = new ObservabilityEventPublisher(function (object $event) use (&$events): void {
 *     $events[] = $event;
 * });
 * $span = new Span(SpanContext::create(), 'charge', SpanKind::Client);
 *
 * $publisher->onSpanStarted($span);
 * $span->setStatus(SpanStatus::Error, 'payment declined')->end();
 * $publisher->onSpanEnded($span);
 *
 * [$started, $ended] = $events;
 * assert($started instanceof SpanStartedEvent && $ended instanceof SpanEndedEvent);
 * assert($ended->status === SpanStatus::Error);
 * ```
 *
 * References: ADR-007; PSR-14.
 *
 * @api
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

    public function onSpanStarted(SpanContract $span): void
    {
        ($this->dispatch)(new SpanStartedEvent(traceId: $span->traceId, spanId: $span->spanId, name: $span->name, kind: $span->kind, parentSpanId: $span->parentSpanId));
    }

    public function onSpanEnded(Span $span): void
    {
        ($this->dispatch)(new SpanEndedEvent(
            traceId: $span->traceId,
            spanId: $span->spanId,
            name: $span->name,
            status: $span->status,
            durationMs: (float) $span->durationNanoseconds() / 1e6,
            attributeCount: count($span->attributes),
            eventCount: count($span->events),
        ));
    }

    /** @param array<string, string> $labels */
    public function onMetricRecorded(
        string $name,
        MetricType $type,
        float $value,
        array $labels = [],
    ): void {
        ($this->dispatch)(new MetricRecordedEvent(name: $name, type: $type, value: $value, labels: $labels));
    }

    public function onExportCompleted(
        string $exporterClass,
        int $itemCount,
        bool $success,
        float $durationMs = 0.0,
    ): void {
        ($this->dispatch)(new ExportCompletedEvent(exporterClass: $exporterClass, itemCount: $itemCount, success: $success, durationMs: $durationMs));
    }
}
