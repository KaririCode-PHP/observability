<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\MetricType;

/**
 * Published when a metric value is recorded, for real-time alerting,
 * adaptive rate limiting or forwarding to a streaming pipeline.
 *
 * Preconditions: the name and labels are the ones the collector accepted.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Enum\MetricType;
 * use KaririCode\Observability\Event\MetricRecordedEvent;
 * use KaririCode\Observability\Integration\ObservabilityEventPublisher;
 *
 * $events = [];
 * $publisher = new ObservabilityEventPublisher(function (object $event) use (&$events): void {
 *     $events[] = $event;
 * });
 *
 * $publisher->onMetricRecorded('orders_total', MetricType::Counter, 1.0, ['channel' => 'web']);
 *
 * assert($events[0] instanceof MetricRecordedEvent && $events[0]->labels === ['channel' => 'web']);
 * ```
 *
 * References: ADR-007; PSR-14.
 *
 * @api
 */
final readonly class MetricRecordedEvent
{
    /**
     * @param array<string, string> $labels
     */
    public function __construct(
        public string $name,
        public MetricType $type,
        public float $value,
        public array $labels = [],
    ) {}
}
