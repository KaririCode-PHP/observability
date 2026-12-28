<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Circuit breaker position of {@see \KaririCode\Observability\Integration\CircuitBreakingExporter}.
 *
 * Closed lets exports through, Open fast-fails without I/O, HalfOpen lets
 * a single probe decide whether the backend has recovered (ADR-005).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 * use KaririCode\Observability\Enum\CircuitState;
 * use KaririCode\Observability\Integration\CircuitBreakingExporter;
 *
 * $backend = new NullExporter();
 * $exporter = new CircuitBreakingExporter($backend);
 *
 * assert($exporter->state === CircuitState::Closed);
 * ```
 *
 * References: ADR-005; Nygard, Release It! (circuit breaker).
 *
 * @api
 */
enum CircuitState
{
    case Closed;
    case Open;
    case HalfOpen;
}
