<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\HealthCheck;

use KaririCode\Observability\Enum\HealthStatus;

/**
 * Aggregated outcome of HealthChecker::run().
 *
 * The status is derived from the checks in the constructor, so a report
 * can never claim Healthy while holding a failed check. A report without
 * checks is Healthy. Rendering (JSON body, 200/503) belongs to the
 * endpoint that serves it; the report carries no wire format (E-004).
 *
 * Preconditions: checks are keyed by name.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\HealthCheck\HealthReport;
 * use KaririCode\Observability\Core\HealthCheck\HealthResult;
 *
 * $report = new HealthReport([
 *     'database' => HealthResult::healthy(),
 *     'search' => HealthResult::unhealthy('index missing'),
 * ]);
 *
 * $status = $report->isHealthy() ? 200 : 503;
 *
 * assert($status === 503 && array_keys($report->failures()) === ['search']);
 * ```
 *
 * References: SPEC-001 §12; Spec V4.3.3 E-004.
 *
 * @api
 */
final readonly class HealthReport
{
    public HealthStatus $status;

    /** @param array<string, HealthResult> $checks keyed by check name, in registration order */
    public function __construct(
        public array $checks,
    ) {
        $this->status = array_any($checks, static fn(HealthResult $result): bool => !$result->isHealthy())
            ? HealthStatus::Unhealthy
            : HealthStatus::Healthy;
    }

    public function isHealthy(): bool
    {
        return $this->status === HealthStatus::Healthy;
    }

    /** @return array<string, HealthResult> */
    public function failures(): array
    {
        return array_filter($this->checks, static fn(HealthResult $result): bool => !$result->isHealthy());
    }
}
