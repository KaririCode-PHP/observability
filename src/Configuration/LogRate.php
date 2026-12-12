<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Exception\ConfigurationException;

/**
 * Built-in log rate for RateLimitedLogger: lines per second sustained, and
 * the burst a quiet period may accumulate.
 *
 * Preconditions: perSecond > 0 and burst ≥ 1, else ConfigurationException
 * 8208 at construction.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `new LogRate(perSecond: 500.0, burst: 1000.0)`.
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
            throw ConfigurationException::invalidSetting('log rate');
        }
    }
}
