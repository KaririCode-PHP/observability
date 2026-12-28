<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Configuration\QueueWorkerOptions;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Core\Exporter\ExportRetrier;
use KaririCode\Observability\Core\Security\SecurityEvent;
use KaririCode\Observability\Enum\LogLevel;

/**
 * Worker side of QueueExporter: pops serialized batches from a
 * TelemetryQueue and exports them through the real exporter.
 *
 * With a PayloadSigner in its options it verifies each envelope first and
 * drops, with a crypt_decrypt_fail security event, any it cannot verify;
 * unserialize() then builds only the allowed classes
 * (QueueExporter::SPAN_CLASSES by default) and drops incomplete objects
 * (Spec V4.3.3 §23.4). One failing batch never stops the loop.
 *
 * Preconditions: the options name the producers' channel and signer; the
 * shouldStop closure returns true to end the loop.
 *
 * Thread-safety: one worker per process or fiber; the queue arbitrates
 * between workers.
 *
 * Side effects: removes payloads from the queue, exports them, and sleeps
 * through the injected sleeper while the queue is empty.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\TelemetryQueue;
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 * use KaririCode\Observability\Integration\QueueExporter;
 * use KaririCode\Observability\Integration\QueueWorker;
 *
 * $queue = new class implements TelemetryQueue {
 *     public array $pushed = [];
 *     public function push(string $channel, string $payload): void { $this->pushed[] = $payload; }
 *     public function pop(string $channel): ?string { return array_shift($this->pushed); }
 * };
 * (new QueueExporter(new NullExporter(), $queue))->export(['span-1']);
 * $backend = new NullExporter();
 * $worker = new QueueWorker($backend, $queue);
 *
 * $worker->run(static fn(): bool => $backend->exportCount() === 1);
 *
 * assert($queue->pushed === []);
 * ```
 *
 * References: ADR-006, ADR-013, ADR-017, ADR-018.
 *
 * @api
 */
final readonly class QueueWorker
{
    private QueueWorkerOptions $options;

    /** @var \Closure(int): void */
    private \Closure $sleep;

    /** @param ?\Closure(int): void $sleep waits the given milliseconds while the queue is empty */
    public function __construct(
        private Exporter $delegate,
        private TelemetryQueue $queue,
        ?QueueWorkerOptions $options = null,
        ?\Closure $sleep = null,
    ) {
        $this->options = $options ?? new QueueWorkerOptions();
        $this->sleep = $sleep ?? ExportRetrier::sleeping();
    }

    /** @param ?\Closure(): bool $shouldStop checked before each poll; null runs until the process ends */
    public function run(?\Closure $shouldStop = null): void
    {
        while ($shouldStop === null || $shouldStop() !== true) {
            $items = $this->nextBatch();

            if ($items === []) {
                ($this->sleep)($this->options->pollIntervalMs);

                continue;
            }

            try {
                $this->delegate->export($items);
            } catch (\Throwable) {
                // Fail-open: one bad batch must not stop the worker
            }
        }
    }

    /** @return list<mixed> */
    private function nextBatch(): array
    {
        $items = [];
        for ($i = 0; $i < $this->options->batchSize; $i++) {
            $payload = $this->pop();
            if ($payload === null) {
                break;
            }
            array_push($items, ...$this->decode($payload));
        }

        return $items;
    }

    private function pop(): ?string
    {
        try {
            $payload = $this->queue->pop($this->options->channel);
        } catch (\Throwable) {
            return null; // An unreachable transport reads as an empty queue
        }

        return $payload === '' ? null : $payload;
    }

    /** @return list<mixed> */
    private function decode(string $envelope): array
    {
        $payload = $this->options->signer === null ? $envelope : $this->options->signer->verify($envelope);
        if ($payload === null) {
            $this->options->securityEvents?->record(
                new SecurityEvent(type: 'crypt_decrypt_fail', level: LogLevel::Warning, description: 'A telemetry queue envelope failed its signature check', source: 'queue'),
            );

            return []; // Unsigned, altered or foreign: never reaches unserialize()
        }

        $allowed = $this->options->allowedClasses === [] ? QueueExporter::SPAN_CLASSES : $this->options->allowedClasses;

        try {
            $decoded = @unserialize($payload, ['allowed_classes' => $allowed]);
        } catch (\Throwable) {
            return []; // Malformed or type-incompatible payload
        }

        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(
            $decoded,
            static fn(mixed $item): bool => !$item instanceof \__PHP_Incomplete_Class,
        ));
    }
}
