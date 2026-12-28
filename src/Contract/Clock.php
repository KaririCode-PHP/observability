<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use Psr\Clock\ClockInterface;

/**
 * Time source of the whole package: wall-clock time through PSR-20 and a
 * nanosecond timestamp for span timing.
 *
 * Extending PSR-20 lets the same object serve kariricode/circuit-breaker
 * and kariricode/rate-limiter, which already take a PSR-20 clock.
 * nanotime() counts nanoseconds since the Unix epoch and never goes
 * backwards; tests inject FrozenClock instead of sleeping (Spec V4.3.3
 * §19.2).
 *
 * Preconditions: nanotime() is monotonic within a process; subtracting two
 * readings gives an elapsed time, never a negative one.
 *
 * Thread-safety: implementations hold no mutable state shared between
 * fibers, or none that a reading changes.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\Clock;
 * use KaririCode\Observability\Core\FrozenClock;
 *
 * $clock = new FrozenClock();
 *
 * $start = $clock->nanotime();
 * $clock->advanceNanos(12_500_000);
 * $elapsedMs = ($clock->nanotime() - $start) / 1e6;
 *
 * assert($clock instanceof Clock && $elapsedMs === 12.5);
 * ```
 *
 * References: ADR-010, ADR-014; PSR-20.
 *
 * @api
 */
interface Clock extends ClockInterface
{
    /** Nanoseconds since the Unix epoch, advancing monotonically. */
    public function nanotime(): int;
}
