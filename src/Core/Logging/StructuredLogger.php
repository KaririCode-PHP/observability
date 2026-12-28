<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Structured logger with a processor chain and trace correlation.
 *
 * Processing pipeline: build the entry (with the trace and span ids of the
 * tracer's active span) → processors, which may enrich or drop it →
 * handlers. Entries below the minimum level are discarded first. A
 * failing handler never prevents the next one from running. When a
 * processor throws, its work on the entry, which may be the redaction, is
 * not done: an entry without the message and the context, which names the
 * processor and the class of the failure, takes the place of the first.
 *
 * Preconditions: handlers are callables that take a LogEntry; the stock
 * handlers are invokable.
 *
 * Thread-safety: register processors and handlers at boot; logging calls
 * keep no per-entry state on the instance.
 *
 * Side effects: the writes of its handlers.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * $tracer = new Tracer();
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger(LogLevel::Info, tracer: $tracer, channel: 'orders');
 * $logger->addHandler($handler);
 *
 * $span = $tracer->startSpan('checkout');
 * $logger->debug('not recorded');
 * $logger->info('Order placed', ['order_id' => 42]);
 * $span->end();
 *
 * assert(count($handler->captured()) === 1);
 * assert($handler->captured()[0]->traceId === $span->traceId);
 * ```
 *
 * References: ADR-001, ADR-014; SPEC-001 §7.
 *
 * @api
 */
final class StructuredLogger implements EntryRecorder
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
        $this->record(level: $level, message: $message, context: $context);
    }

    /**
     * @internal
     */
    #[\Override]
    public function record(LogLevel $level, string $message, array $context = []): ?LogEntry
    {
        if (!$level->isAtLeast($this->minimumLevel)) {
            return null;
        }

        $entry = $this->buildEntry(level: $level, message: $message, context: $context);

        // Run through processor chain — null return means drop
        foreach ($this->processors as $processor) {
            try {
                $processed = $processor->process($entry);
            } catch (\Throwable $failure) {
                $processed = self::withheld(entry: $entry, processor: $processor, failure: $failure);
            }

            if ($processed === null) {
                return null;
            }

            $entry = $processed;
        }

        foreach ($this->handlers as $handler) {
            try {
                $handler($entry);
            } catch (\Throwable) {
                // Logging must never throw — graceful degradation
            }
        }

        return $entry;
    }

    #[\Override]
    public function emergency(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Emergency, message: $message, context: $context);
    }

    #[\Override]
    public function alert(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Alert, message: $message, context: $context);
    }

    #[\Override]
    public function critical(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Critical, message: $message, context: $context);
    }

    #[\Override]
    public function error(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Error, message: $message, context: $context);
    }

    #[\Override]
    public function warning(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Warning, message: $message, context: $context);
    }

    #[\Override]
    public function notice(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Notice, message: $message, context: $context);
    }

    #[\Override]
    public function info(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Info, message: $message, context: $context);
    }

    #[\Override]
    public function debug(string $message, array $context = []): void
    {
        $this->record(level: LogLevel::Debug, message: $message, context: $context);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private static function withheld(LogEntry $entry, LogProcessor $processor, \Throwable $failure): LogEntry
    {
        return new LogEntry(
            level: $entry->level,
            message: 'Log entry withheld: a processor failed.',
            context: ['processor' => get_debug_type($processor), 'exception' => get_debug_type($failure)],
            timestamp: $entry->timestamp,
            traceId: $entry->traceId,
            spanId: $entry->spanId,
            channel: $entry->channel,
        );
    }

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

        return new LogEntry(level: $level, message: $message, context: $context, timestamp: (float) $this->clock->nanotime() / 1e9, traceId: $traceId, spanId: $spanId, channel: $this->channel);
    }
}
