<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;

/**
 * Links a metric sample to the trace that produced it.
 *
 * Prometheus OpenMetrics 1.0 exemplar format:
 * metric_name{labels} value # {trace_id="...",span_id="..."} sample_value timestamp
 *
 * Enables "click-to-trace" in Grafana: see a spike → jump to the exact trace.
 */
final readonly class Exemplar
{
    public function __construct(
        public string $traceId,
        public string $spanId,
        public float $value,
        public float $timestamp = 0.0,
    ) {}

    public static function fromContext(?string $traceId, ?string $spanId, float $value, ?Clock $clock = null): ?self
    {
        if ($traceId === null || $spanId === null) {
            return null;
        }

        return new self($traceId, $spanId, $value, (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }
}
