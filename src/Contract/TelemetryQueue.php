<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

/**
 * Transport that carries serialized telemetry batches from the process
 * that records them to a worker that exports them.
 *
 * A port the application implements: adapting kariricode/queue, a Redis
 * list or SQS takes a few lines, and this package depends on no queue
 * library (Spec V4.3.3 §31).
 *
 * Preconditions: payloads are opaque strings. pop() returns null when the
 * channel is empty and does not block longer than the transport's own poll.
 * Thread-safety: one instance may be shared by the fibers of a process.
 * Side effects: push() writes to the transport; pop() removes what it returns.
 *
 * Example:
 *
 *     final class RedisTelemetryQueue implements TelemetryQueue
 *     {
 *         public function __construct(private \Redis $redis) {}
 *         public function push(string $channel, string $payload): void { $this->redis->rPush($channel, $payload); }
 *         public function pop(string $channel): ?string { return $this->redis->lPop($channel) ?: null; }
 *     }
 *
 * References: ADR-013, SPEC-001 §8.
 *
 * @api
 */
interface TelemetryQueue
{
    public function push(string $channel, string $payload): void;

    public function pop(string $channel): ?string;
}
