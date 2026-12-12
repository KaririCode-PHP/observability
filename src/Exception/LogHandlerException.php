<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A log handler could not write its destination.
 *
 * StructuredLogger catches it, so an application never fails because a
 * log sink did; it surfaces when a handler is used directly. The message
 * omits the path, which may reveal deployment layout. Family Runtime;
 * code 8230 (ObCode).
 *
 * Preconditions: failed() takes the handler's short name.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `(new FileHandler('/read-only/app.log'))($entry)` throws failed().
 *
 * References: ADR-021; Spec V4.3.3 E-047.
 *
 * @api
 */
final class LogHandlerException extends RuntimeException
{
    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function failed(string $handler): self
    {
        return new self(ObCode::LogHandlerFailed, "{$handler} cannot open its destination: check the configured path and permissions.");
    }
}
