<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Observability bridge for kariricode/event-dispatcher.
 *
 * Instruments event dispatch with tracing spans and dispatch counters.
 * Register as an event listener wrapper in the DI configuration.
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
        $this->metrics->gauge('events.listener_count', (float) $listenerCount, ['event' => $eventName]);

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
