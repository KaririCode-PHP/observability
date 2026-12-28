<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\HealthCheck\Check;

use KaririCode\Observability\Contract\HealthCheck;
use KaririCode\Observability\Core\HealthCheck\HealthResult;

/**
 * Liveness probe for any PDO connection: runs `SELECT 1`.
 *
 * PDO::ATTR_TIMEOUT is applied where the driver supports it. Drivers
 * without it (pdo_pgsql) raise on setAttribute(); that is ignored, so the
 * probe does not report a healthy PostgreSQL server as unreachable —
 * configure connect_timeout/statement_timeout in the DSN instead.
 *
 * Preconditions: the PDO connection is the application's own, already
 * configured; the probe changes only its timeout attribute. A failure
 * message carries the driver's exception message (host, user), so the
 * report is for operators only.
 *
 * Thread-safety: uses the connection it is given; do not share that
 * connection with a query running at the same time.
 *
 * Side effects: one query on the connection.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\HealthCheck\Check\DatabaseCheck;
 *
 * $check = new DatabaseCheck(new \PDO('sqlite::memory:'), timeoutSeconds: 2);
 *
 * $result = $check->check();
 *
 * assert($result->isHealthy() && $result->message === 'OK');
 * ```
 *
 * References: SPEC-001 §12.
 *
 * @api
 */
final class DatabaseCheck implements HealthCheck
{
    public function __construct(
        private readonly \PDO $pdo,
        private readonly int $timeoutSeconds = 3,
    ) {}

    #[\Override]
    public function check(): HealthResult
    {
        try {
            $this->pdo->setAttribute(\PDO::ATTR_TIMEOUT, $this->timeoutSeconds);
        } catch (\PDOException) {
            // Driver without ATTR_TIMEOUT: the query below still decides
        }

        try {
            $statement = $this->pdo->query('SELECT 1');

            if ($statement === false) {
                return HealthResult::unhealthy('SELECT 1 returned false');
            }

            $statement->closeCursor();

            return HealthResult::healthy();
        } catch (\Throwable $exception) {
            return HealthResult::unhealthy("Database unreachable: {$exception->getMessage()}");
        }
    }
}
