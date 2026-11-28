<?php

declare(strict_types=1);

namespace KaririCode\Observability\HealthCheck;

use KaririCode\Observability\Enum\HealthStatus;

/**
 * Outcome of one health check: status, message and probe duration.
 *
 * Checks return it without a duration; HealthChecker stamps the measured
 * time through withDuration(). isHealthy() is a method because readonly
 * classes cannot declare property hooks (E-002).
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
        return new self($this->status, $this->message, $durationMs);
    }

    public function isHealthy(): bool
    {
        return $this->status === HealthStatus::Healthy;
    }
}
