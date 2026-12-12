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
 * Example: `new Telemetry($tracer, $metrics, clock: new FrozenClock())`.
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
