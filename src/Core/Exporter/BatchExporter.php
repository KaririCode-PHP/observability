<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Contract\Exporter;

/**
 * Wraps a delegate exporter with in-memory batching and retries.
 *
 * Accumulates items and flushes when the batch threshold is reached or
 * flush() is called; the provider's shutdown function drains the last
 * batch. A failed export is retried under the injected RetryPolicy, or
 * ExponentialBackoffPolicy (2 retries, 10 ms base) without one.
 *
 * Preconditions: batchSize ≥ 1; the delegate is not shared with another
 * batching wrapper.
 *
 * Thread-safety: one buffer per instance, not synchronized; give each
 * worker its own exporter chain.
 *
 * Side effects: calls the delegate; sleeps between attempts through the
 * injected sleeper; keeps up to batchSize items in memory.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\BatchExporter;
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 *
 * $backend = new NullExporter();
 * $exporter = new BatchExporter($backend, batchSize: 3);
 *
 * $exporter->export(['span-1']);
 * $exporter->export(['span-2']);
 * assert($backend->exportCount() === 0);
 *
 * $exporter->export(['span-3']);
 * assert($backend->exportCount() === 1);
 * ```
 *
 * References: ADR-003, ADR-013.
 *
 * @api
 */
final class BatchExporter implements Exporter
{
    /** @var list<mixed> */
    private array $buffer = [];

    private readonly ExportRetrier $retrier;

    /** @param ?\Closure(int): void $sleep waits the given milliseconds between attempts (default: usleep) */
    public function __construct(
        private readonly Exporter $delegate,
        private readonly int $batchSize = 512,
        ?RetryPolicy $retryPolicy = null,
        ?\Closure $sleep = null,
    ) {
        $this->retrier = new ExportRetrier(
            $retryPolicy ?? new ExponentialBackoffPolicy(maxRetries: 2, baseDelayMs: 10),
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

        return $this->exportWithRetry($batch);
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();
        $this->delegate->shutdown();
    }

    /** @param list<mixed> $batch */
    /** @param list<mixed> $batch */
    private function exportWithRetry(array $batch): bool
    {
        return $this->retrier->run(fn(): bool => $this->delegate->export($batch), $this->delegate::class);
    }
}
