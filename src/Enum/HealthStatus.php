<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Outcome of one health check or of the aggregated report.
 *
 * Pure enum (E-003): the JSON string or HTTP status a probe endpoint
 * answers with is the endpoint's decision, not part of the domain.
 */
enum HealthStatus
{
    case Healthy;
    case Unhealthy;
}
