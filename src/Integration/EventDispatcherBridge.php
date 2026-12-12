<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Traces and counts the dispatches of kariricode/event-dispatcher: one
 * INTERNAL span per dispatch, a counter per event and the number of
 * listeners that ran.
 *
 * beforeDispatch() starts the span; afterDispatch() or onError() ends the
 * active span, so the three hooks must run in that order on one fiber.
 *
 * Preconditions: hooks are called in pairs, beforeDispatch() then
 * afterDispatch() or onError(), with nothing else starting a span between
 * them.
 *
 * Thread-safety: stateless; the active span is per fiber.
 *
 * Side effects: a span and metric writes (events.dispatched,
 * events.listener_count, events.errors).
 *
 * Example:
 *
 *     $bridge->beforeDispatch(OrderPlaced::class);
 *     $listeners = $dispatcher->dispatch($event);
 *     $bridge->afterDispatch(OrderPlaced::class, $listeners);
 *
 * References: ADR-007; SPEC-001 §11.
 *
 * @api
 */
final class EventDispatcherBridge
{
    public function __construct(
        private readonly MetricCollector $metrics,
        private readonly ?Tracer $tracer = null,
    ) {}

    public function beforeDispatch(string $eventName): void
    {
        $this->tracer?->startSpan("event.{$eventName}", SpanKind::Internal);
        $this->metrics->increment('events.dispatched', labels: ['event' => $eventName]);
    }

    public function afterDispatch(string $eventName, int $listenerCount): void
    {
        $this->metrics->gauge(name: 'events.listener_count', value: (float) $listenerCount, labels: ['event' => $eventName]);

        $activeSpan = $this->tracer?->activeSpan();
        $activeSpan?->setAttribute('event.listener_count', $listenerCount);
        $activeSpan?->end();
    }

    public function onError(string $eventName, \Throwable $error): void
    {
        $this->metrics->increment('events.errors', labels: ['event' => $eventName]);

        $activeSpan = $this->tracer?->activeSpan();
        $activeSpan?->recordException($error);
        $activeSpan?->setStatus(SpanStatus::Error, $error->getMessage());
        $activeSpan?->end();
    }
}
