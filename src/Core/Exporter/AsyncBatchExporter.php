<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Contract\Exporter;

/**
 * Batch exporter that retries under a RetryPolicy and counts the batches
 * it had to drop; retries block the caller for the policy's delays.
 *
 * Buffers items and flushes to the delegate when the batch threshold is
 * reached or flush() is called. Without an injected RetryPolicy it uses
 * ExponentialBackoffPolicy (3 retries, 100 ms base, ±25 % jitter). The name
 * predates the policy: nothing here runs asynchronously — wrap the delegate
 * in an adapter from kariricode/async-primitives for that.
 *
 * Preconditions: batchSize ≥ 1; the sleeper waits the milliseconds it is
 * given (tests pass one that records instead).
 *
 * Thread-safety: one buffer per instance, not synchronized; give each
 * worker its own exporter chain.
 *
 * Side effects: calls the delegate; sleeps through the injected sleeper;
 * keeps up to batchSize items in memory.
 *
 * Example:
 *
 *     $exporter = new AsyncBatchExporter($otlp, batchSize: 256, retryPolicy: $policy);
 *     $exporter->export($spans);
 *     $dropped = $exporter->droppedBatchCount();
 *
 * References: ADR-003, ADR-013.
 *
 * @api
 */
final class AsyncBatchExporter implements Exporter
{
    /** @var list<mixed> */
    private array $buffer = [];

    private int $retryCount = 0;

    private readonly ExportRetrier $retrier;

    /** @param ?\Closure(int): void $sleep waits the given milliseconds between attempts (default: usleep) */
    public function __construct(
        private readonly Exporter $delegate,
        private readonly int $batchSize = 512,
        ?RetryPolicy $retryPolicy = null,
        ?\Closure $sleep = null,
    ) {
        $this->retrier = new ExportRetrier(
            $retryPolicy ?? new ExponentialBackoffPolicy(maxRetries: 3, baseDelayMs: 100),
            $sleep ?? ExportRetrier::sleeping(),
        );
    }

    #[\Override]
    public function export(array $items): bool
    {
        array_push($this->buffer, ...$items);

        if (count($this->buffer) >= $this->batchSize) {
            return $this->flush();
        }

        return true;
    }

    #[\Override]
    public function flush(): bool
    {
        if ($this->buffer === []) {
            return true;
        }

        $batch = $this->buffer;
        $this->buffer = [];

        return $this->sendWithRetry($batch);
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();
        $this->delegate->shutdown();
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @param list<mixed> $batch */
    private function sendWithRetry(array $batch): bool
    {
        if ($this->retrier->run(fn(): bool => $this->delegate->export($batch), $this->delegate::class)) {
            return true;
        }

        $this->retryCount++;

        return false;
    }

    public function droppedBatchCount(): int
    {
        return $this->retryCount;
    }

    public function pendingCount(): int
    {
        return count($this->buffer);
    }
}
