<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Clock;

/**
 * Clock for tests: time moves only when the test moves it, so durations and
 * timestamps are asserted exactly instead of slept for.
 *
 * Wall time (now()) and the nanosecond reading (nanotime()) are separate:
 * advance() and setNow() move the first, advanceNanos() the second, which
 * is what span durations use.
 *
 * Preconditions: advanceNanos() takes a non-negative amount, or nanotime()
 * would go backwards, which the Clock contract forbids.
 *
 * Thread-safety: mutable on purpose; one instance per test.
 *
 * Side effects: the advance methods change the clock's state.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $clock = new FrozenClock();
 * $span = (new Tracer(clock: $clock))->startSpan('resize-image');
 * $clock->advanceNanos(5_000_000);
 * $span->end();
 *
 * assert($span->durationNanoseconds() === 5_000_000);
 * ```
 *
 * References: Spec V4.3.3 §19.2; PSR-20.
 *
 * @api
 */
final class FrozenClock implements Clock
{
    private int $nanos;

    public function __construct(
        private \DateTimeImmutable $now = new \DateTimeImmutable('2025-01-01T00:00:00Z'),
        int $startNanos = 1_000_000_000,
    ) {
        $this->nanos = $startNanos;
    }

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    #[\Override]
    public function nanotime(): int
    {
        return $this->nanos;
    }

    public function advance(\DateInterval $interval): void
    {
        $this->now = $this->now->add($interval);
    }

    public function advanceNanos(int $nanos): void
    {
        $this->nanos += $nanos;
    }

    public function setNow(\DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
