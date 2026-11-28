<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Queue;

use KaririCode\Observability\Contract\TelemetryQueue;

/** In-memory TelemetryQueue: one FIFO list per channel. */
final class InMemoryQueue implements TelemetryQueue
{
    /** @var array<string, list<string>> */
    private array $channels = [];

    #[\Override]
    public function push(string $channel, string $payload): void
    {
        $this->channels[$channel][] = $payload;
    }

    #[\Override]
    public function pop(string $channel): ?string
    {
        $queue = $this->channels[$channel] ?? [];
        if ($queue === []) {
            return null;
        }

        $payload = array_shift($queue);
        $this->channels[$channel] = $queue;

        return $payload;
    }

    public function size(string $channel): int
    {
        return count($this->channels[$channel] ?? []);
    }
}
