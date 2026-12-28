<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;

/**
 * One structured log record: level, message, context, timestamp, channel
 * and, when it was written inside a span, the trace and span ids.
 *
 * Processors never change an entry; they return a new one (redaction,
 * enrichment, fingerprints), and handlers format what reaches them.
 *
 * Preconditions: the timestamp is Unix seconds with a fractional part;
 * create() stamps the current time.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $entry = LogEntry::create(LogLevel::Info, 'Order placed', ['order_id' => 42]);
 *
 * $traced = $entry->withTraceContext(str_repeat('a', 32), str_repeat('b', 16));
 *
 * assert($traced->traceId === str_repeat('a', 32) && $entry->traceId === null);
 * assert($traced->context === ['order_id' => 42]);
 * ```
 *
 * References: ADR-001; SPEC-001 §7.
 *
 * @api
 */
final readonly class LogEntry
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public LogLevel $level,
        public string $message,
        public array $context = [],
        public float $timestamp = 0.0,
        public ?string $traceId = null,
        public ?string $spanId = null,
        public string $channel = 'app',
    ) {}

    /**
     * @param array<string, mixed> $context
     */
    public static function create(LogLevel $level, string $message, array $context = []): self
    {
        return new self(level: $level, message: $message, context: $context, timestamp: (float) new SystemClock()->nanotime() / 1e9);
    }

    public function withTraceContext(string $traceId, string $spanId): self
    {
        return new self(
            level: $this->level,
            message: $this->message,
            context: $this->context,
            timestamp: $this->timestamp,
            traceId: $traceId,
            spanId: $spanId,
            channel: $this->channel,
        );
    }
}
