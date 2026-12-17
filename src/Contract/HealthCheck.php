<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\HealthCheck\HealthResult;

/**
 * Probes one dependency (database, cache, external service) and reports
 * whether the process can rely on it.
 *
 * HealthChecker runs every registered probe, times it with the injected
 * clock and turns an exception thrown by a probe into an unhealthy
 * result, so one failing probe never hides the others.
 *
 * Preconditions: check() returns within the probe's own timeout; it must
 * not wait indefinitely on the dependency.
 *
 * Thread-safety: a probe may run while other requests are served; it keeps
 * no state between runs.
 *
 * Side effects: whatever the probe needs to reach its dependency (a query,
 * a ping, an HTTP request).
 *
 * Example:
 *
 *     final class DatabaseCheck implements HealthCheck
 *     {
 *         public function __construct(private \PDO $pdo) {}
 *         public function check(): HealthResult
 *         {
 *             $this->pdo->query('SELECT 1');
 *             return HealthResult::healthy('database reachable');
 *         }
 *     }
 *
 * References: SPEC-001 §12.
 *
 * @api
 */
interface HealthCheck
{
    public function check(): HealthResult;
}
