<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\HealthCheck;

use KaririCode\Observability\Enum\HealthStatus;

/**
 * Outcome of one health check: status, message and probe duration.
 *
 * Checks return it without a duration; HealthChecker stamps the measured
 * time through withDuration(). isHealthy() is a method because readonly
 * classes cannot declare property hooks (E-002).
 *
 * Preconditions: the message may reveal internals — CacheCheck and
 * DatabaseCheck put the driver's exception message in it — so serve the
 * report to operators, not on a public endpoint.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\HealthCheck\HealthResult;
 *
 * $result = HealthResult::unhealthy('replica lag above 30 s')->withDuration(4.2);
 *
 * assert(!$result->isHealthy() && $result->durationMs === 4.2);
 * ```
 *
 * References: SPEC-001 §12; Spec V4.3.3 E-002.
 *
 * @api
 */
final readonly class HealthResult
{
    public function __construct(
        public HealthStatus $status,
        public string $message = '',
        public float $durationMs = 0.0,
    ) {}

    public static function healthy(string $message = 'OK'): self
    {
        return new self(HealthStatus::Healthy, $message);
    }

    public static function unhealthy(string $message): self
    {
        return new self(HealthStatus::Unhealthy, $message);
    }

    public function withDuration(float $durationMs): self
    {
        return new self(status: $this->status, message: $this->message, durationMs: $durationMs);
    }

    public function isHealthy(): bool
    {
        return $this->status === HealthStatus::Healthy;
    }
}
