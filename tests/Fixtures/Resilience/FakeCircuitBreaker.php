<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Resilience;

use KaririCode\Contract\Resilience\CircuitBreaker;

/**
 * CircuitBreaker that either runs every call (counting failures) or
 * rejects every call, as an open breaker does.
 */
final class FakeCircuitBreaker implements CircuitBreaker
{
    public int $calls = 0;

    public int $failures = 0;

    public function __construct(
        private readonly bool $open = false,
    ) {}

    #[\Override]
    public function execute(callable $operation): mixed
    {
        $this->calls++;
        if ($this->open) {
            throw new RejectedCall();
        }

        try {
            return $operation();
        } catch (\Throwable $failure) {
            $this->failures++;

            throw $failure;
        }
    }

    #[\Override]
    public function isOpen(): bool
    {
        return $this->open;
    }
}
