<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The stream a JsonExporter writes to cannot be opened.
 *
 * The message never contains the stream URI, which may hold
 * credentials.
 * Family Runtime; code 8214 (ObCode::ExportStreamUnavailable).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\JsonExporter;
 * use KaririCode\Observability\Exception\ExportStreamUnavailableException;
 * use KaririCode\Observability\Exception\ObCode;
 *
 * $exporter = new JsonExporter(sys_get_temp_dir() . '/missing-' . getmypid() . '/spans.ndjson');
 *
 * try {
 *     $exporter->export([]);
 * } catch (ExportStreamUnavailableException $refused) {
 *     assert($refused->errorCode === ObCode::ExportStreamUnavailable);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005, ADR-021, ADR-024; Specification 4.8.1 E-047.
 *
 * @api
 */
final class ExportStreamUnavailableException extends RuntimeException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ExportStreamUnavailable, message: $message);
    }

    public static function cannotOpen(): self
    {
        return new self('Cannot open the export stream: check the configured stream URI and its permissions.');
    }
}
