<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Outcome of one health check or of the aggregated report.
 *
 * Pure enum (E-003): the JSON string or HTTP status a probe endpoint
 * answers with is the endpoint's decision, not part of the domain.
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
 * use KaririCode\Observability\Core\HealthCheck\HealthChecker;
 * use KaririCode\Observability\Enum\HealthStatus;
 *
 * $report = (new HealthChecker())->run();
 *
 * $code = $report->status === HealthStatus::Healthy ? 200 : 503;
 *
 * assert($code === 200);
 * ```
 *
 * References: SPEC-001 §12; Spec V4.3.3 E-003.
 *
 * @api
 */
enum HealthStatus
{
    case Healthy;
    case Unhealthy;
}
