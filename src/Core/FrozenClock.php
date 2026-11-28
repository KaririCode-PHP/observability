<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Clock;

/**
 * Deterministic clock for testing. Time advances only via explicit calls.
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
