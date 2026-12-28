<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;

/**
 * How a Span records: its limits, its clock and the callback that runs
 * once when it ends.
 *
 * A Parameter Object (Spec V4.3.3 §13). Tracer builds one per tracer and
 * passes it to every span. The span copies the values and keeps no
 * reference, so ended spans still serialize for QueueExporter.
 *
 * Preconditions: the onEnd callback must not throw; it runs inside
 * Span::end().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\SpanLimits;
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Core\Tracing\SpanOptions;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $ended = [];
 * $options = new SpanOptions(
 *     limits: new SpanLimits(maxEvents: 1),
 *     onEnd: function (Span $span) use (&$ended): void { $ended[] = $span->name; },
 * );
 * $span = new Span(SpanContext::create(), 'export', SpanKind::Internal, $options);
 * $span->addEvent('started')->addEvent('dropped');
 * $span->end();
 * $span->end();
 *
 * assert($ended === ['export'] && count($span->events) === 1);
 * ```
 *
 * References: ADR-016.
 *
 * @api
 */
final readonly class SpanOptions
{
    /** @param ?\Closure(Span): void $onEnd */
    public function __construct(
        public SpanLimits $limits = new SpanLimits(),
        public Clock $clock = new SystemClock(),
        public ?\Closure $onEnd = null,
    ) {}
}
