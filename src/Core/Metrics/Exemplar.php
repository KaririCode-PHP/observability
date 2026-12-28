<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;

/**
 * Links a metric sample to the trace that produced it, so a spike on a
 * dashboard leads to one of the traces behind it.
 *
 * OpenMetrics 1.0 renders it after the sample:
 * `metric_name{labels} value # {trace_id="…",span_id="…"} sample_value timestamp`.
 * Prometheus text 0.0.4 has no exemplars, which is why only the OpenMetrics
 * mode of PrometheusExporter writes them.
 *
 * Preconditions: the ids are the W3C ids of a recorded span; fromContext()
 * returns null when either is missing.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Metrics\Exemplar;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 *
 * $span = SpanContext::create();
 *
 * $exemplar = Exemplar::fromContext($span->traceId, $span->spanId, 0.42, new FrozenClock());
 *
 * assert($exemplar?->traceId === $span->traceId && $exemplar->value === 0.42);
 * assert(Exemplar::fromContext(null, null, 0.42) === null);   // no span, no exemplar
 * ```
 *
 * References: ADR-010; OpenMetrics 1.0, exemplars.
 *
 * @api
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

        return new self(traceId: $traceId, spanId: $spanId, value: $value, timestamp: (float) ($clock ?? new SystemClock())->nanotime() / 1e9);
    }
}
