<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A log handler could not write its destination.
 *
 * StructuredLogger catches it, so an application never fails because a
 * log sink did; it surfaces when a handler is used directly. The message
 * omits the path, which may reveal deployment layout.
 *
 * Example: `(new FileHandler('/read-only/app.log'))($entry)` throws failed().
 */
final class LogHandlerException extends ObservabilityException implements Runtime
{
    public static function failed(string $handler): self
    {
        return new self("{$handler} cannot open its destination: check the configured path and permissions.", 8230);
    }
}
