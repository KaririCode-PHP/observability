<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\HealthCheck;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\HealthCheck;
use KaririCode\Observability\Core\SystemClock;

/**
 * Runs the registered checks and aggregates them into a HealthReport.
 *
 * A check that throws, or a callable that returns anything other than a
 * HealthResult, counts as Unhealthy: a failing probe never breaks the
 * endpoint that serves it. Every result carries its measured duration.
 *
 * Preconditions: each check bounds its own time; run() calls them one
 * after the other. The message of an exception becomes the message of the
 * result, so the report is for operators only.
 *
 * Thread-safety: register at boot; run() keeps no state between calls.
 *
 * Side effects: whatever the checks do to reach their dependencies.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\HealthCheck\Check\DatabaseCheck;
 * use KaririCode\Observability\Core\HealthCheck\HealthChecker;
 * use KaririCode\Observability\Core\HealthCheck\HealthResult;
 * use KaririCode\Observability\Enum\HealthStatus;
 *
 * $checker = new HealthChecker();
 * $checker->register('database', new DatabaseCheck(new \PDO('sqlite::memory:')));
 * $checker->register('queue', static fn() => HealthResult::unhealthy('12000 jobs waiting'));
 *
 * $report = $checker->run();
 *
 * assert($report->status === HealthStatus::Unhealthy);
 * assert(array_keys($report->failures()) === ['queue']);
 * ```
 *
 * References: SPEC-001 §12.
 *
 * @api
 */
final class HealthChecker
{
    /** @var array<string, HealthCheck|\Closure(): mixed> */
    private array $checks = [];

    public function __construct(
        private readonly Clock $clock = new SystemClock(),
    ) {}

    /** @param HealthCheck|callable(): HealthResult $check */
    public function register(string $name, HealthCheck|callable $check): void
    {
        $this->checks[$name] = $check instanceof HealthCheck ? $check : $check(...);
    }

    public function run(): HealthReport
    {
        $results = [];

        foreach ($this->checks as $name => $check) {
            $start = $this->clock->nanotime();
            $result = $this->probe($check);
            $results[$name] = $result->withDuration(round((float) ($this->clock->nanotime() - $start) / 1e6, 2));
        }

        return new HealthReport($results);
    }

    /** @param HealthCheck|\Closure(): mixed $check */
    private function probe(HealthCheck|\Closure $check): HealthResult
    {
        try {
            $result = $check instanceof HealthCheck ? $check->check() : $check();
        } catch (\Throwable $exception) {
            return HealthResult::unhealthy($exception->getMessage());
        }

        return $result instanceof HealthResult
            ? $result
            : HealthResult::unhealthy('Check returned ' . get_debug_type($result) . ' instead of a HealthResult');
    }
}
