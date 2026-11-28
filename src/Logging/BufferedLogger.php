<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Decorator that buffers log entries and flushes in batches.
 *
 * Reduces I/O overhead in high-throughput scenarios. Critical+
 * level entries trigger an immediate flush to avoid losing
 * important data if the process crashes.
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
        $entry = LogEntry::create($level, $message, $context);
        $this->buffer[] = $entry;

        // Always delegate to the inner logger
        $this->delegate->log($level, $message, $context);

        // Flush on critical+ or batch threshold
        if ($level->isAtLeast($this->immediateFlushLevel) || count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    #[\Override]
    public function emergency(string $message, array $context = []): void
    {
        $this->log(LogLevel::Emergency, $message, $context);
    }

    #[\Override]
    public function alert(string $message, array $context = []): void
    {
        $this->log(LogLevel::Alert, $message, $context);
    }

    #[\Override]
    public function critical(string $message, array $context = []): void
    {
        $this->log(LogLevel::Critical, $message, $context);
    }

    #[\Override]
    public function error(string $message, array $context = []): void
    {
        $this->log(LogLevel::Error, $message, $context);
    }

    #[\Override]
    public function warning(string $message, array $context = []): void
    {
        $this->log(LogLevel::Warning, $message, $context);
    }

    #[\Override]
    public function notice(string $message, array $context = []): void
    {
        $this->log(LogLevel::Notice, $message, $context);
    }

    #[\Override]
    public function info(string $message, array $context = []): void
    {
        $this->log(LogLevel::Info, $message, $context);
    }

    #[\Override]
    public function debug(string $message, array $context = []): void
    {
        $this->log(LogLevel::Debug, $message, $context);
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
