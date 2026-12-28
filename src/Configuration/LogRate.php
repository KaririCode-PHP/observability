<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Exception\InvalidSettingException;

/**
 * Built-in log rate for RateLimitedLogger: lines per second sustained, and
 * the burst a quiet period may accumulate.
 *
 * Preconditions: perSecond > 0 and burst ≥ 1, else InvalidSettingException
 * at construction.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\LogRate;
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Integration\RateLimitedLogger;
 *
 * $handler = new NullHandler(capture: true);
 * $structured = new StructuredLogger();
 * $structured->addHandler($handler);
 *
 * $rate = new LogRate(perSecond: 1.0, burst: 2.0);
 * $logger = new RateLimitedLogger($structured, rate: $rate, clock: new FrozenClock());
 * foreach (range(1, 5) as $n) {
 *     $logger->info("cache miss {$n}");
 * }
 *
 * assert(count($handler->captured()) === 2 && $logger->droppedCount === 3);
 * ```
 *
 * References: ADR-013; token bucket (Turner, 1986).
 *
 * @api
 */
final readonly class LogRate
{
    public function __construct(
        public float $perSecond = 1000.0,
        public float $burst = 2000.0,
    ) {
        if ($perSecond <= 0.0 || $burst < 1.0) {
            throw InvalidSettingException::outOfRange('log rate');
        }
    }
}
