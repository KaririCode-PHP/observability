<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * An export to a telemetry backend failed.
 *
 * Exporters report failure by returning false; this exception carries that
 * failure to a RetryPolicy or a CircuitBreaker, which decide on a
 * Throwable. The message never contains the endpoint or stream URI, which
 * may hold credentials.
 *
 * Example: `ExportException::failed(OtlpJsonExporter::class)`.
 */
final class ExportException extends ObservabilityException implements Runtime
{
    public static function failed(string $exporter): self
    {
        return new self("Export through {$exporter} failed; the retry policy or circuit breaker decides what follows.", 8210);
    }

    public static function streamUnavailable(): self
    {
        return new self('Cannot open the export stream: check the configured stream URI and its permissions.', 8214);
    }
}
