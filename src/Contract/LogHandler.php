<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Writes a log entry to one destination: a file, a stream, a socket or an
 * external service.
 *
 * A handler may throw when its write fails (StreamHandler throws
 * LogHandlerException when the stream cannot be opened); StructuredLogger
 * catches it, so the sibling handlers still run and the code that logs is
 * never interrupted. The stock handlers are invokable, which is how the
 * logger takes them.
 *
 * Preconditions: the entry has already passed every LogProcessor of the
 * logger.
 *
 * Thread-safety: one handler may receive entries from several fibers; a
 * handler that writes to a shared resource serializes its own writes.
 *
 * Side effects: the write to its destination.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\LogHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $alerts = new class implements LogHandler {
 *     public array $messages = [];
 *     public function handle(LogEntry $entry): void { $this->messages[] = $entry->message; }
 * };
 *
 * $logger = new StructuredLogger();
 * $logger->addHandler($alerts->handle(...));   // addHandler() takes a callable
 * $logger->error('Payment gateway unreachable');
 *
 * assert($alerts->messages === ['Payment gateway unreachable']);
 * ```
 *
 * References: ADR-001, ADR-014; SPEC-001 §7.
 *
 * @api
 */
interface LogHandler
{
    public function handle(LogEntry $entry): void;
}
