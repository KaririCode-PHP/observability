<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * An exporter reported that an export to its backend failed.
 *
 * Exporters report failure by returning false; this exception carries
 * that failure to a RetryPolicy or a CircuitBreaker, which decide on a
 * Throwable. The message never contains the endpoint, which may hold
 * credentials.
 * Family Runtime; code 8210 (ObCode::ExportFailed).
 *
 * Preconditions: reportedBy() takes the exporter's class name.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\RetryPolicy;
 * use KaririCode\Observability\Core\Exporter\ExportRetrier;
 * use KaririCode\Observability\Exception\ExportFailedException;
 *
 * $policy = new class implements RetryPolicy {
 *     public ?\Throwable $seen = null;
 *     public function shouldRetry(\Throwable $error, int $attempt): bool
 *     {
 *         $this->seen = $error;
 *         return false;
 *     }
 *     public function delayMilliseconds(\Throwable $error, int $attempt): int { return 0; }
 * };
 *
 * (new ExportRetrier($policy, static fn() => null))->run(static fn() => false, 'otlp');
 *
 * assert($policy->seen instanceof ExportFailedException && $policy->seen->exporter === 'otlp');
 * ```
 *
 * References: ADR-005, ADR-013, ADR-021, ADR-024; Specification 4.8.1 E-047.
 *
 * @api
 */
final class ExportFailedException extends RuntimeException
{
    /** The exporter that failed. */
    public private(set) string $exporter = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ExportFailed, message: $message);
    }

    public static function reportedBy(string $exporter): self
    {
        $failed = new self('Export through ' . self::quote($exporter) . ' failed; the retry policy or circuit breaker decides what follows.');
        $failed->exporter = $exporter;

        return $failed;
    }
}
