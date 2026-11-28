<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Resilience;

use KaririCode\Contract\Resilience\CallNotPermittedException;

/** CallNotPermittedException as an open breaker throws it. */
final class RejectedCall extends \RuntimeException implements CallNotPermittedException
{
    public function __construct(
        public readonly ?int $retryAfterSeconds = 30,
    ) {
        parent::__construct('Circuit open');
    }
}
