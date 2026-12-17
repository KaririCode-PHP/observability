<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Non-blocking export: the request thread enqueues, a worker exports
 * (ADR-006).
 *
 * Items travel through the queue with serialize(), because spans keep
 * their state in private properties that JSON cannot carry. The worker
 * restores them with an explicit allowed_classes list, and a PayloadSigner
 * lets it reject an altered or foreign payload before unserialize() runs.
 *
 * Queue mode needs a TelemetryQueue (push() on the producer side, pop() on
 * the worker), e.g. an adapter of kariricode/queue. Without a queue, or
 * after a failed enqueue, batches are held in memory and exported by the
 * delegate on flush() or shutdown().
 *
 * Preconditions: the queue is trusted infrastructure; producers and
 * workers share the signer's key.
 *
 * Thread-safety: the fallback buffer is per instance and not
 * synchronized.
 *
 * Side effects: writes to the queue; the fallback keeps batches in memory
 * and calls the delegate on flush().
 *
 * Example:
 *
 *     $exporter = new QueueExporter($otlp, $telemetryQueue, signer: new PayloadSigner($key));
 *     $exporter->export($spans);   // enqueued; QueueWorker exports them
 *
 * References: ADR-006, ADR-013, ADR-017; SPEC-001 §8.
 *
 * @api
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
