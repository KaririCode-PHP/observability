<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Resilience;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;

/** RateLimiter answering a fixed decision, or failing like an unreachable store. */
final class FakeRateLimiter implements RateLimiter
{
    /** @var list<string> */
    public array $keys = [];

    public function __construct(
        private readonly bool $allowed = true,
        private readonly bool $unreachable = false,
    ) {}

    #[\Override]
    public function attempt(string $key, int $cost = 1): RateLimitDecision
    {
        $this->keys[] = $key;
        if ($this->unreachable) {
            throw new \RuntimeException('Limiter store unreachable');
        }

        return new FixedDecision($this->allowed, retryAfter: $this->allowed ? 0 : 1);
    }

    #[\Override]
    public function peek(string $key): RateLimitDecision
    {
        return new FixedDecision($this->allowed);
    }

    #[\Override]
    public function reset(string $key): void {}
}
