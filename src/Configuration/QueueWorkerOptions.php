<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\Integration\PayloadSigner;

/**
 * Settings of QueueWorker: channel, batch size, idle poll interval, the
 * classes unserialize() may instantiate, the signer that verifies each
 * envelope and the recorder of rejected ones.
 *
 * An empty allowedClasses list means QueueExporter::SPAN_CLASSES.
 *
 * Preconditions: batchSize ≥ 1 and pollIntervalMs ≥ 1, else
 * InvalidSettingException; the signer holds the producers' key.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\QueueWorkerOptions;
 * use KaririCode\Observability\Contract\TelemetryQueue;
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 * use KaririCode\Observability\Integration\QueueWorker;
 *
 * $options = new QueueWorkerOptions(batchSize: 500, pollIntervalMs: 50);
 *
 * $queue = new class implements TelemetryQueue {
 *     public function push(string $channel, string $payload): void {}
 *     public function pop(string $channel): ?string { return null; }
 * };
 * $waited = [];
 * $worker = new QueueWorker(new NullExporter(), $queue, $options, function (int $ms) use (&$waited) {
 *     $waited[] = $ms;
 * });
 * $worker->run(function () use (&$waited): bool { return $waited !== []; });
 *
 * assert($waited === [50]);
 * ```
 *
 * References: ADR-006, ADR-017, ADR-018.
 *
 * @api
 */
final readonly class QueueWorkerOptions
{
    /** @param list<class-string> $allowedClasses */
    public function __construct(
        public string $channel = 'observability.telemetry',
        public int $batchSize = 100,
        public int $pollIntervalMs = 100,
        public array $allowedClasses = [],
        public ?PayloadSigner $signer = null,
        public ?SecurityEventRecorder $securityEvents = null,
    ) {
        if ($batchSize < 1 || $pollIntervalMs < 1) {
            throw InvalidSettingException::outOfRange('queue worker');
        }
    }
}
