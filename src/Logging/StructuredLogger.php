<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Structured logger with processor chain and trace context correlation.
 *
 * Processing pipeline: buildEntry → processors (enrich/filter) → handlers.
 * A processor returning null drops the entry. A failing handler never
 * prevents subsequent handlers from executing (graceful degradation).
 */
final class StructuredLogger implements Logger
{
    /** @var list<LogProcessor> */
    private array $processors = [];

    /** @var list<callable(LogEntry): void> */
    private array $handlers = [];

    public function __construct(
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        private readonly ?Tracer $tracer = null,
        private readonly string $channel = 'app',
        private readonly Clock $clock = new SystemClock(),
    ) {}

    public function addProcessor(LogProcessor $processor): void
    {
        $this->processors[] = $processor;
    }

    /** @param callable(LogEntry): void $handler */
    public function addHandler(callable $handler): void
    {
        $this->handlers[] = $handler;
    }

    #[\Override]
    public function log(LogLevel $level, string $message, array $context = []): void
    {
        if (!$level->isAtLeast($this->minimumLevel)) {
            return;
        }

        $entry = $this->buildEntry($level, $message, $context);

        // Run through processor chain — null return means drop
        foreach ($this->processors as $processor) {
            $entry = $processor->process($entry);
            if ($entry === null) {
                return;
            }
        }

        foreach ($this->handlers as $handler) {
            try {
                $handler($entry);
            } catch (\Throwable) {
                // Logging must never throw — graceful degradation
            }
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

    // ── Internal ─────────────────────────────────────────────────────────

    /** @param array<string, mixed> $context */
    private function buildEntry(LogLevel $level, string $message, array $context): LogEntry
    {
        $traceId = null;
        $spanId = null;

        $activeSpan = $this->tracer?->activeSpan();
        if ($activeSpan !== null) {
            $traceId = $activeSpan->traceId;
            $spanId = $activeSpan->spanId;
        }

        return new LogEntry($level, $message, $context, (float) $this->clock->nanotime() / 1e9, $traceId, $spanId, $this->channel);
    }
}
