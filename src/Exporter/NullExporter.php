<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exporter;

use KaririCode\Observability\Contract\Exporter;

/**
 * Discards all exported data. Used when telemetry is disabled
 * or in test suites where export side-effects are unwanted.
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
