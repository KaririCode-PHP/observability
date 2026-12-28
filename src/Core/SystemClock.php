<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Clock;

/**
 * Production clock: Unix-epoch nanoseconds that advance monotonically.
 *
 * The wall clock is read once (microsecond precision) at construction and
 * every later reading adds the hrtime() delta. Durations therefore never
 * go backwards when NTP adjusts the system clock, and timestamps satisfy
 * the OTLP `*_time_unix_nano` fields, which are defined as nanoseconds
 * since the Unix epoch. Raw hrtime() values start at an arbitrary origin
 * (usually boot) and would place exported spans near 1970.
 *
 * Preconditions: a long-running worker accepts that nanotime() drifts from
 * the wall clock by whatever NTP corrects after construction.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: reads the system clocks.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\SystemClock;
 *
 * $clock = new SystemClock();
 *
 * $start = $clock->nanotime();
 * $elapsed = $clock->nanotime() - $start;
 *
 * assert($elapsed >= 0);
 * assert(abs($start / 1e9 - $clock->now()->getTimestamp()) < 5);   // Unix epoch nanoseconds
 * ```
 *
 * References: ADR-010; OTLP common (time_unix_nano); PSR-20.
 *
 * @api
 */
final class SystemClock implements Clock
{
    private readonly int $epochAnchorNs;
    private readonly int $monotonicAnchorNs;

    public function __construct()
    {
        $this->monotonicAnchorNs = (int) hrtime(true);
        $this->epochAnchorNs = (int) round(microtime(true) * 1e6) * 1_000;
    }

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now');
    }

    #[\Override]
    public function nanotime(): int
    {
        return $this->epochAnchorNs + ((int) hrtime(true) - $this->monotonicAnchorNs);
    }
}
