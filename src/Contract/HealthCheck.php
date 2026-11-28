<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\HealthCheck\HealthResult;

/**
 * Single-probe health check returning a pass/fail result.
 *
 * Implementations verify a specific dependency (database, cache,
 * external service) and return a HealthResult within a timeout.
 * Exceptions thrown during check are caught by the HealthChecker
 * and converted to unhealthy results.
 */
interface HealthCheck
{
    public function check(): HealthResult;
}
