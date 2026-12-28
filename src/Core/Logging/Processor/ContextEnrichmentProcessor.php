<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Processor;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Core\Tracing\CurrentContext;
use KaririCode\Observability\ValueObject\LogEntry;
use KaririCode\Observability\ValueObject\RequestId;

/**
 * Correlates every log line with the trace and the request it belongs to.
 *
 * Adds hostname and PID, the trace and span IDs of the CurrentContext when
 * the entry has none, and the RequestId stored by RequestIdMiddleware —
 * the log half of ARFA 1.3 P5's correlated signals.
 *
 * Preconditions: the ContextStorage is the one the tracer writes; without
 * one, only hostname and PID are added.
 *
 * Thread-safety: hostname and PID are read once; the trace is read per
 * entry from the current fiber's context.
 *
 * Side effects: none; it returns a new LogEntry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 * use KaririCode\Observability\ValueObject\RequestId;
 *
 * $storage = new FiberContextStorage();
 * $storage->store(RequestId::class, RequestId::fromHeader('req-8f31') ?? RequestId::generate());
 *
 * $processor = new ContextEnrichmentProcessor($storage);
 * $entry = $processor->process(LogEntry::create(LogLevel::Info, 'Order placed'));
 *
 * assert($entry->context['request_id'] === 'req-8f31' && isset($entry->context['pid']));
 * ```
 *
 * References: ADR-012, SPEC-001 §6.
 *
 * @api
 */
final class ContextEnrichmentProcessor implements LogProcessor
{
    private readonly string $hostname;

    private readonly int $pid;

    public function __construct(
        private readonly ?ContextStorage $contextStorage = null,
    ) {
        $host = gethostname();
        $this->hostname = $host === false || $host === '' ? 'unknown' : $host;
        $pid = getmypid();
        $this->pid = $pid === false ? 0 : $pid;
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $current = $this->contextStorage === null ? null : CurrentContext::of($this->contextStorage);
        $requestId = $this->contextStorage?->find(RequestId::class);

        $context = array_merge($entry->context, ['hostname' => $this->hostname, 'pid' => $this->pid]);
        if ($requestId !== null) {
            $context['request_id'] = $requestId->value;
        }

        return new LogEntry(
            level: $entry->level,
            message: $entry->message,
            context: $context,
            timestamp: $entry->timestamp,
            traceId: $entry->traceId ?? $current?->traceId,
            spanId: $entry->spanId ?? $current?->spanId,
            channel: $entry->channel,
        );
    }
}
