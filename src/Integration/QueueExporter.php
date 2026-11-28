<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Tracing\SpanContext;
use KaririCode\Observability\Tracing\SpanImpl;

/**
 * Non-blocking export: the request thread enqueues, a worker exports
 * (ADR-006).
 *
 * Items travel through the queue with serialize(), because spans keep
 * their state in private properties that JSON cannot carry. The worker
 * restores them with an explicit allowed_classes list, so a tampered
 * payload cannot instantiate arbitrary classes. The queue must still be
 * trusted infrastructure.
 *
 * Queue mode needs a TelemetryQueue (`push(string $channel, string $payload)`
 * (producer) and `pop(string $channel): ?string` (worker), e.g.
 * kariricode/queue. Without a queue, batches are held in memory until
 * flush() or shutdown().
 */
final class QueueExporter implements Exporter
{
    /** @var list<class-string> */
    public const array SPAN_CLASSES = [
        SpanImpl::class,
        SpanContext::class,
        SpanLimits::class,
        SystemClock::class,
        SpanKind::class,
        SpanStatus::class,
    ];

    /** @var list<list<mixed>> */
    private array $buffer = [];

    /** Batches held in memory (standalone mode, or after a failed enqueue). */
    public int $pendingCount {
        get => count($this->buffer);
    }

    public function __construct(
        private readonly Exporter $delegate,
        private readonly ?TelemetryQueue $queue = null,
        private readonly string $channel = 'observability.telemetry',
        private readonly ?PayloadSigner $signer = null,
    ) {}

    #[\Override]
    public function export(array $items): bool
    {
        if ($items === []) {
            return true;
        }

        if ($this->queue !== null && $this->enqueue($this->queue, $items)) {
            return true;
        }

        // Standalone buffer, or fallback after a failed enqueue
        $this->buffer[] = $items;

        return $this->queue === null;
    }

    /** Exports buffered batches synchronously through the delegate. */
    #[\Override]
    public function flush(): bool
    {
        $batches = $this->buffer;
        $this->buffer = [];
        $success = true;

        foreach ($batches as $batch) {
            try {
                $success = $this->delegate->export($batch) && $success;
            } catch (\Throwable) {
                $success = false;
            }
        }

        try {
            return $this->delegate->flush() && $success;
        } catch (\Throwable) {
            return false;
        }
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();

        try {
            $this->delegate->shutdown();
        } catch (\Throwable) {
            // Shutdown never raises (ADR-003)
        }
    }

    /** @param list<mixed> $items */
    /** @param list<mixed> $items */
    private function enqueue(TelemetryQueue $queue, array $items): bool
    {
        try {
            $payload = serialize($items);
            $queue->push($this->channel, $this->signer?->sign($payload) ?? $payload);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
