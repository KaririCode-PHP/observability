<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\MetricType;

/**
 * Single metric reading captured at a specific instant.
 *
 * Carries the metric name, type, numeric value, labels, and timestamp.
 * Immutable per ARFA 1.3 P1 — once recorded, a data point never changes.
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
        return new self($name, MetricType::Counter, $value, $labels, (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }

    /** @param array<string, string> $labels */
    public static function gauge(string $name, float $value, array $labels = [], ?Clock $clock = null): self
    {
        return new self($name, MetricType::Gauge, $value, $labels, (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }

    /** @param array<string, string> $labels */
    public static function histogram(string $name, float $value, array $labels = [], ?Clock $clock = null): self
    {
        return new self($name, MetricType::Histogram, $value, $labels, (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }
}
