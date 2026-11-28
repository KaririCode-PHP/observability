<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

/**
 * Emitted after a batch export cycle completes.
 *
 * Reports the number of items exported, whether the export
 * succeeded, and the elapsed time. Useful for monitoring
 * exporter health and backpressure detection.
 */
final readonly class ExportCompletedEvent
{
    public function __construct(
        public string $exporterClass,
        public int $itemCount,
        public bool $success,
        public float $durationMs,
    ) {}
}
