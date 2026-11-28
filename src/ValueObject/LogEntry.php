<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;

/**
 * Immutable structured log record with trace correlation fields.
 *
 * Each LogEntry is self-contained: level, message, context, timestamp,
 * and optional trace/span IDs for cross-pillar correlation.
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
        return new self($level, $message, $context, (float) new SystemClock()->nanotime() / 1e9);
    }

    public function withTraceContext(string $traceId, string $spanId): self
    {
        return new self(
            $this->level,
            $this->message,
            $this->context,
            $this->timestamp,
            $traceId,
            $spanId,
            $this->channel,
        );
    }
}
