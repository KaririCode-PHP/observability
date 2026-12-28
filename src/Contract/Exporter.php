<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

/**
 * Ships recorded telemetry (spans, log entries, metric points) to a
 * backend, the last step of the export chain the provider builds.
 *
 * export() hands over a batch; true means the backend took it or it is
 * buffered for a later flush, false that it was refused after the
 * implementation's own retries. Failures never reach application code:
 * the caller decides whether a false result is worth logging.
 *
 * Preconditions: the items are of the kind the implementation exports;
 * export() and flush() are not called after shutdown().
 *
 * Thread-safety: implementations that buffer keep one buffer per instance;
 * share an instance between fibers only through the provider's chain.
 *
 * Side effects: network or file I/O when a batch is sent; buffering
 * implementations keep the items in memory until flush().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\Exporter;
 * use KaririCode\Observability\Core\Exporter\BatchExporter;
 *
 * $backend = new class implements Exporter {
 *     public array $received = [];
 *     public function export(array $items): bool { array_push($this->received, ...$items); return true; }
 *     public function flush(): bool { return true; }
 *     public function shutdown(): void {}
 * };
 *
 * $exporter = new BatchExporter($backend, batchSize: 100);
 * $exporter->export(['span-1', 'span-2']);
 * assert($backend->received === []);   // still buffered
 *
 * $exporter->flush();
 * assert($backend->received === ['span-1', 'span-2']);
 * ```
 *
 * References: ADR-003, ADR-005, ADR-006, ADR-010; SPEC-001 §8.
 *
 * @api
 */
interface Exporter
{
    /** @param list<mixed> $items */
    public function export(array $items): bool;

    public function flush(): bool;

    public function shutdown(): void;
}
