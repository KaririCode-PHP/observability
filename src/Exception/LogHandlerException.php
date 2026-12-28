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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\StreamHandler;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\Exception\LogHandlerException;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $handler = new StreamHandler(sys_get_temp_dir() . '/missing-' . getmypid() . '/app.log');
 *
 * try {
 *     $handler->handle(LogEntry::create(LogLevel::Info, 'Order placed'));
 * } catch (LogHandlerException $refused) {
 *     assert($refused->handler === 'StreamHandler');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-021; Spec V4.3.3 E-047.
 *
 * @api
 */
final class LogHandlerException extends RuntimeException
{
    /** The handler that cannot open its destination. */
    public private(set) string $handler = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::LogHandlerFailed, message: $message);
    }

    public static function failed(string $handler): self
    {
        $failed = new self(self::quote($handler) . ' cannot open its destination: check the configured path and permissions.');
        $failed->handler = $handler;

        return $failed;
    }
}
