<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Exporter;

use KaririCode\Observability\Contract\Exporter;

/** Records every call; can be told to report failure or to throw. */
final class SpyExporter implements Exporter
{
    /** @var list<list<mixed>> */
    public private(set) array $batches = [];

    public private(set) int $exportCalls = 0;

    public private(set) int $flushCalls = 0;

    public private(set) int $shutdownCalls = 0;

    public int $exportedCount {
        get => array_sum(array_map(count(...), $this->batches));
    }

    public function __construct(
        public bool $succeeds = true,
        private readonly bool $throws = false,
    ) {}

    public function export(array $items): bool
    {
        $this->exportCalls++;

        if ($this->throws) {
            throw new \RuntimeException('backend down');
        }

        $this->batches[] = $items;

        return $this->succeeds;
    }

    public function flush(): bool
    {
        $this->flushCalls++;

        return true;
    }

    public function shutdown(): void
    {
        $this->shutdownCalls++;
    }
}
