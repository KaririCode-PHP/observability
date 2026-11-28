<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Integration\PayloadSigner;
use KaririCode\Observability\Security\SecurityEventRecorder;

/**
 * Settings of QueueWorker: channel, batch size, idle poll
 * interval and the classes unserialize() may instantiate.
 *
 * Preconditions: batchSize ≥ 1 and pollIntervalMs ≥ 1, else
 * ConfigurationException 8208.
 *
 * Example: `new QueueWorkerOptions(batchSize: 500, pollIntervalMs: 50)`.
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
            throw ConfigurationException::invalidSetting('queue worker');
        }
    }
}
