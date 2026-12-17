<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * An export to a telemetry backend failed.
 *
 * Exporters report failure by returning false; this exception carries that
 * failure to a RetryPolicy or a CircuitBreaker, which decide on a
 * Throwable. The message never contains the endpoint or stream URI, which
 * may hold credentials. Family Runtime; codes 8210 and 8214 (ObCode).
 *
 * Preconditions: failed() takes the exporter's class name.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `ExportException::failed(OtlpJsonExporter::class)`.
 *
 * References: ADR-005, ADR-013, ADR-021; Spec V4.3.3 E-047.
 *
 * @api
 */
final class ExportException extends RuntimeException
{
    /** The exporter that failed. */
    public private(set) ?string $exporter = null;

    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function failed(string $exporter): self
    {
        $failed = new self(ObCode::ExportFailed, 'Export through ' . self::quote($exporter) . ' failed; the retry policy or circuit breaker decides what follows.');
        $failed->exporter = $exporter;

        return $failed;
    }

    public static function streamUnavailable(): self
    {
        return new self(ObCode::ExportStreamUnavailable, 'Cannot open the export stream: check the configured stream URI and its permissions.');
    }
}
