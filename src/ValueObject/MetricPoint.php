<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\MetricType;

/**
 * One metric reading at an instant: name, kind, value, labels and time,
 * for code that hands single readings to an exporter or a listener rather
 * than going through a collector.
 *
 * Preconditions: the name and labels follow the collector's rules; the
 * timestamp is Unix seconds, read from the given clock or SystemClock.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Enum\MetricType;
 * use KaririCode\Observability\ValueObject\MetricPoint;
 *
 * $point = MetricPoint::gauge('queue_depth', 12.0, ['queue' => 'mail'], new FrozenClock());
 *
 * assert($point->type === MetricType::Gauge && $point->value === 12.0);
 * assert($point->timestamp === 1.0);   // the clock's nanotime, in seconds
 * ```
 *
 * References: ADR-016; OpenMetrics 1.0.
 *
 * @api
 */
final readonly class MetricPoint
{
    /** @param array<string, string> $labels */
    public function __construct(
        public string $name,
        public MetricType $type,
        public float $value,
        public array $labels = [],
        public float $timestamp = 0.0,
    ) {}

    /** @param array<string, string> $labels */
    public static function counter(string $name, float $value, array $labels = [], ?Clock $clock = null): self
    {
        return new self(name: $name, type: MetricType::Counter, value: $value, labels: $labels, timestamp: (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }

    /** @param array<string, string> $labels */
    public static function gauge(string $name, float $value, array $labels = [], ?Clock $clock = null): self
    {
        return new self(name: $name, type: MetricType::Gauge, value: $value, labels: $labels, timestamp: (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }

    /** @param array<string, string> $labels */
    public static function histogram(string $name, float $value, array $labels = [], ?Clock $clock = null): self
    {
        return new self(name: $name, type: MetricType::Histogram, value: $value, labels: $labels, timestamp: (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }
}
