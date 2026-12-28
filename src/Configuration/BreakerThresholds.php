<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Exception\InvalidSettingException;

/**
 * Settings of CircuitBreakingExporter's built-in breaker: consecutive
 * failures that open it and seconds it stays open before one probe.
 *
 * Ignored when a CircuitBreaker from kariricode/contract is injected —
 * that breaker has its own settings.
 *
 * Preconditions: failureThreshold ≥ 1 and cooldownSeconds ≥ 0 (0 probes on
 * the next call), else InvalidSettingException.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\BreakerThresholds;
 * use KaririCode\Observability\Contract\Exporter;
 * use KaririCode\Observability\Enum\CircuitState;
 * use KaririCode\Observability\Integration\CircuitBreakingExporter;
 *
 * $dead = new class implements Exporter {
 *     public function export(array $items): bool { return false; }
 *     public function flush(): bool { return false; }
 *     public function shutdown(): void {}
 * };
 *
 * $thresholds = new BreakerThresholds(failureThreshold: 2, cooldownSeconds: 10);
 * $exporter = new CircuitBreakingExporter($dead, thresholds: $thresholds);
 * $exporter->export(['span']);
 * $exporter->export(['span']);
 *
 * assert($exporter->state === CircuitState::Open);
 * ```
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
            throw InvalidSettingException::outOfRange('circuit breaker thresholds');
        }
    }
}
