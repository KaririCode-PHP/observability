<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Clock;

use KaririCode\Observability\Contract\Clock;

/** Clock whose nanotime() advances by a fixed step on every read, so a measured duration is exact. */
final class SteppingClock implements Clock
{
    public function __construct(
        private int $nanos = 1_000_000_000,
        private readonly int $step = 2_000_000,
    ) {}

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-01T00:00:00Z');
    }

    #[\Override]
    public function nanotime(): int
    {
        return $this->nanos += $this->step;
    }
}
