<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Observability\Contract\Exporter;

/**
 * Discards everything it is given, when telemetry is disabled or a test
 * wants the export step without its I/O.
 *
 * It still counts the export() calls, which lets a test assert that the
 * chain reached the exporter.
 *
 * Preconditions: none.
 *
 * Thread-safety: the counter is not synchronized; one instance per test.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $exporter = new NullExporter();
 *     $tracer = new TracerImpl(exporter: $exporter);
 *
 * References: ADR-003.
 *
 * @api
 */
final class NullExporter implements Exporter
{
    private int $exportCount = 0;

    #[\Override]
    public function export(array $items): bool
    {
        $this->exportCount++;
        return true;
    }

    #[\Override]
    public function flush(): bool
    {
        return true;
    }

    #[\Override]
    public function shutdown(): void {}

    public function exportCount(): int
    {
        return $this->exportCount;
    }
}
