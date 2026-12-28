<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * A logger that tells which entry it wrote, so BufferedLogger exports what
 * is left after the processors and not what the caller passed.
 *
 * Preconditions: none beyond those of Logger::log().
 *
 * Thread-safety: that of the logger.
 *
 * Side effects: those of Logger::log(), which writes the same entry.
 *
 * Example: `new StructuredLogger()->record(LogLevel::Info, 'Order placed')`
 * is the entry its handlers received.
 *
 * References: ADR-003, ADR-025; SPEC-001 §7.
 *
 * @internal
 */
interface EntryRecorder extends Logger
{
    /**
     * Logs, and returns the entry; null when it was dropped by the minimum
     * level, a processor or the rate limit.
     *
     * @param array<string, mixed> $context
     */
    public function record(LogLevel $level, string $message, array $context = []): ?LogEntry;
}
