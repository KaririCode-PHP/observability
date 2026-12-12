<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Exception\ConfigurationException;

/**
 * Settings of CircuitBreakingExporter's built-in breaker: consecutive
 * failures that open it and seconds it stays open before one probe.
 *
 * Ignored when a CircuitBreaker from kariricode/contract is injected —
 * that breaker has its own settings.
 *
 * Preconditions: failureThreshold ≥ 1 and cooldownSeconds ≥ 0 (0 probes on
 * the next call), else ConfigurationException 8208.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `new BreakerThresholds(failureThreshold: 3, cooldownSeconds: 10)`.
 *
 * References: ADR-005, ADR-013.
 *
 * @api
 */
final readonly class BreakerThresholds
{
    public function __construct(
        public int $failureThreshold = 5,
        public int $cooldownSeconds = 30,
    ) {
        if ($failureThreshold < 1 || $cooldownSeconds < 0) {
            throw ConfigurationException::invalidSetting('circuit breaker thresholds');
        }
    }
}
