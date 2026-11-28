<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Circuit breaker position of {@see \KaririCode\Observability\Integration\CircuitBreakingExporter}.
 *
 * Closed lets exports through, Open fast-fails without I/O, HalfOpen lets
 * a single probe decide whether the backend has recovered (ADR-005).
 */
enum CircuitState
{
    case Closed;
    case Open;
    case HalfOpen;
}
