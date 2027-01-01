<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Core\Redaction\RedactionPass;
use KaririCode\Observability\Core\Redaction\Redactor;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Forwards every entry to the wrapped logger at once and batches what that
 * logger wrote for an Exporter, so the same lines can also be shipped in
 * bulk.
 *
 * The exporter receives the entry after the processors of the wrapped
 * logger, redaction included; an entry below its minimum level, dropped by
 * a processor or over the rate limit is not exported. A Logger of the
 * application does not tell what it wrote: its copy is redacted here with
 * the built-in rule of RedactionProcessor. The buffer holds the data of the
 * objects in a context and not the objects, so what the application changes
 * in them before the export changes nothing in the entry.
 *
 * The batch goes to the exporter when it reaches batchSize, as soon as an
 * entry at or above immediateFlushLevel arrives (Critical by default, so a
 * crash loses as little as possible), on flush() and at destruction.
 * Without an exporter the entries are discarded on flush.
 *
 * Preconditions: batchSize ≥ 1; the exporter accepts LogEntry items, as
 * JsonExporter does; a StructuredLogger redacts only when it has a
 * RedactionProcessor, which the provider adds.
 *
 * Thread-safety: one buffer per instance, not synchronized.
 *
 * Side effects: the wrapped logger's writes; an export call per batch; a
 * batch whose export fails is dropped and its exception goes nowhere; keeps
 * up to batchSize entries in memory.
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
 * assert($bulk->batches === []);   // the entry is still in the buffer
 * $logger->info('Order paid');
 *
 * assert(count($bulk->batches[0]) === 2);
 * ```
 *
 * References: ADR-003, ADR-025; SPEC-001 §7.
 *
 * @api
 */
final class BufferedLogger implements EntryRecorder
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
        $this->record(level: $level, message: $message, context: $context);
    }

    /**
     * @internal
     */
    #[\Override]
    public function record(LogLevel $level, string $message, array $context = []): ?LogEntry
    {
        $entry = WrittenEntry::by(logger: $this->delegate, level: $level, message: $message, context: $context);
        if ($entry !== null) {
            $this->buffer[] = self::withoutObjects($entry);
        }

        // Flush on critical+ or batch threshold
        if ($level->isAtLeast($this->immediateFlushLevel) || count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }

        return $entry;
    }

    private static function withoutObjects(LogEntry $entry): LogEntry
    {
        $data = new RedactionPass(new Redactor(), asData: true)->fields($entry->context);

        return $data === $entry->context ? $entry : new LogEntry(
            level: $entry->level,
            message: $entry->message,
            context: $data,
            timestamp: $entry->timestamp,
            traceId: $entry->traceId,
            spanId: $entry->spanId,
            channel: $entry->channel,
        );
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
        $batch = $this->buffer;
        $this->buffer = [];

        if ($batch === [] || $this->exporter === null) {
            return;
        }

        try {
            $this->exporter->export($batch);
        } catch (\Throwable) {
            // Fail-open: losing a batch must not reach the code that logs
        }
    }

    public function __destruct()
    {
        $this->flush();
    }
}
