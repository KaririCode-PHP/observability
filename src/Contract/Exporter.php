<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

/**
 * Export pipeline for telemetry data (logs, metrics, spans).
 *
 * Implementations batch and ship data to external backends.
 * Must handle failures gracefully — export errors never propagate
 * to application code.
 */
interface Exporter
{
    /** @param list<mixed> $items */
    public function export(array $items): bool;

    public function flush(): bool;

    public function shutdown(): void;
}
