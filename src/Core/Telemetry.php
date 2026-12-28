<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;

/**
 * The services an instrumented call reports to, and the clock that times it.
 *
 * A Parameter Object (Spec V4.3.3 §13): instrumented callables and pipeline
 * decorators take one Telemetry instead of four collaborators. A null pillar
 * is skipped, so a call can be traced without metrics or logged without
 * spans.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable references; the pillars keep their own rules.
 *
 * Side effects: none; it only carries references.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\MethodMetadata;
 * use KaririCode\Observability\Attribute\InstrumentedCallable;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\Telemetry;
 *
 * $metrics = new MetricRegistry();
 * $clock = new FrozenClock();
 * $telemetry = new Telemetry(metrics: $metrics, clock: $clock);
 * $metadata = new MethodMetadata('Report', 'build', null, new Metered(), null, 'report.build');
 * $build = new InstrumentedCallable(
 *     static fn() => $clock->advanceNanos(3_000_000),
 *     $metadata,
 *     $telemetry,
 * );
 *
 * $build();
 *
 * assert($metrics->collect()->histograms['report.build_duration_ms']->sum() === 3.0);
 * ```
 *
 * References: ADR-016.
 *
 * @api
 */
final readonly class Telemetry
{
    public function __construct(
        public ?Tracer $tracer = null,
        public ?MetricCollector $metrics = null,
        public ?Logger $logger = null,
        public Clock $clock = new SystemClock(),
    ) {}
}
