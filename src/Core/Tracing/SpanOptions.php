<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Core\SystemClock;

/**
 * How a SpanImpl records: its limits, its clock and the callback that runs
 * once when it ends.
 *
 * A Parameter Object (Spec V4.3.3 §13). TracerImpl builds one per tracer and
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
 *     new SpanImpl($context, 'db.query', SpanKind::Client, new SpanOptions(clock: $frozenClock));
 *
 * References: ADR-016.
 *
 * @api
 */
final readonly class SpanOptions
{
    /** @param ?\Closure(SpanImpl): void $onEnd */
    public function __construct(
        public SpanLimits $limits = new SpanLimits(),
        public Clock $clock = new SystemClock(),
        public ?\Closure $onEnd = null,
    ) {}
}
