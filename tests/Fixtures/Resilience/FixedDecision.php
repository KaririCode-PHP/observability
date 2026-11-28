<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Resilience;

use KaririCode\Contract\Resilience\RateLimitDecision;

/** RateLimitDecision as a readonly class: plain properties satisfy `{ get; }`. */
final readonly class FixedDecision implements RateLimitDecision
{
    public function __construct(
        public bool $allowed,
        public int $limit = 10,
        public int $remaining = 0,
        public int $retryAfter = 0,
        public int $resetAfter = 1,
    ) {}
}
