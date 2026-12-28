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
 * ```php
 * use KaririCode\Observability\Contract\TelemetryQueue;
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 * use KaririCode\Observability\Integration\QueueExporter;
 *
 * $queue = new class implements TelemetryQueue {
 *     private array $channels = [];
 *     public function push(string $channel, string $payload): void
 *     {
 *         $this->channels[$channel][] = $payload;
 *     }
 *     public function pop(string $channel): ?string
 *     {
 *         return isset($this->channels[$channel]) ? array_shift($this->channels[$channel]) : null;
 *     }
 * };
 *
 * (new QueueExporter(new NullExporter(), $queue, channel: 'spans'))->export(['batch']);
 *
 * assert(unserialize((string) $queue->pop('spans')) === ['batch']);
 * assert($queue->pop('spans') === null);
 * ```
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
