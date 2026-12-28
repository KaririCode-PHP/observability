<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Logs through any Logger and gives the entry that may leave the process.
 *
 * A logger of this library returns the entry it wrote. A Logger of the
 * application says nothing about its processors, so its copy is built here
 * and redacted with the built-in rule: it never holds what the caller wrote
 * under a sensitive name.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: the writes of the logger.
 *
 * Example: `WrittenEntry::by($logger, LogLevel::Info, 'Order placed', [])`
 * logs once and returns the entry, or null when it was dropped.
 *
 * References: ADR-003, ADR-025; CWE-532.
 *
 * @internal
 */
final readonly class WrittenEntry
{
    /** @param array<string, mixed> $context */
    public static function by(Logger $logger, LogLevel $level, string $message, array $context): ?LogEntry
    {
        if ($logger instanceof EntryRecorder) {
            return $logger->record(level: $level, message: $message, context: $context);
        }

        $logger->log(level: $level, message: $message, context: $context);

        return new RedactionProcessor()->process(LogEntry::create(level: $level, message: $message, context: $context));
    }
}
