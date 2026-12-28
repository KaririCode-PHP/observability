<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Forwards every entry to the wrapped logger at once and batches a copy for
 * an Exporter, so the same lines can also be shipped in bulk.
 *
 * The batch goes to the exporter when it reaches batchSize, as soon as an
 * entry at or above immediateFlushLevel arrives (Critical by default, so a
 * crash loses as little as possible), on flush() and at destruction.
 * Without an exporter the copies are discarded on flush.
 *
 * Preconditions: batchSize ≥ 1; the exporter accepts LogEntry items, which
 * JsonExporter does not, and redacts them itself: a copy is taken before
 * any processor runs, so it holds secrets as the caller wrote them.
 *
 * Thread-safety: one buffer per instance, not synchronized.
 *
 * Side effects: the wrapped logger's writes; an export call per batch,
 * whose exception leaves the log call or the destructor; keeps up to
 * batchSize entries in memory.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\Exporter;
 * use KaririCode\Observability\Core\Logging\BufferedLogger;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 *
 * $bulk = new class implements Exporter {
 *     public array $batches = [];
 *     public function export(array $items): bool { $this->batches[] = $items; return true; }
 *     public function flush(): bool { return true; }
 *     public function shutdown(): void {}
 * };
 *
 * $logger = new BufferedLogger(new StructuredLogger(), $bulk, batchSize: 2);
 * $logger->info('Order placed');
 * assert($bulk->batches === []);   // the copy is still in the buffer
 * $logger->info('Order paid');
 *
 * assert(count($bulk->batches[0]) === 2);
 * ```
 *
 * References: ADR-003; SPEC-001 §7.
 *
 * @api
 */
final class BufferedLogger implements Logger
{
    /** @var list<LogEntry> */
    private array $buffer = [];

    public function __construct(
        private readonly Logger $delegate,
        private readonly ?Exporter $exporter = null,
        private readonly int $batchSize = 100,
        private readonly LogLevel $immediateFlushLevel = LogLevel::Critical,
    ) {}

    #[\Override]
    public function log(LogLevel $level, string $message, array $context = []): void
    {
        $entry = LogEntry::create(level: $level, message: $message, context: $context);
        $this->buffer[] = $entry;

        // Always delegate to the inner logger
        $this->delegate->log(level: $level, message: $message, context: $context);

        // Flush on critical+ or batch threshold
        if ($level->isAtLeast($this->immediateFlushLevel) || count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    #[\Override]
    public function emergency(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Emergency, message: $message, context: $context);
    }

    #[\Override]
    public function alert(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Alert, message: $message, context: $context);
    }

    #[\Override]
    public function critical(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Critical, message: $message, context: $context);
    }

    #[\Override]
    public function error(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Error, message: $message, context: $context);
    }

    #[\Override]
    public function warning(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Warning, message: $message, context: $context);
    }

    #[\Override]
    public function notice(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Notice, message: $message, context: $context);
    }

    #[\Override]
    public function info(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Info, message: $message, context: $context);
    }

    #[\Override]
    public function debug(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Debug, message: $message, context: $context);
    }

    public function flush(): void
    {
        if ($this->buffer === [] || $this->exporter === null) {
            $this->buffer = [];
            return;
        }

        $this->exporter->export($this->buffer);
        $this->buffer = [];
    }

    public function __destruct()
    {
        $this->flush();
    }
}
