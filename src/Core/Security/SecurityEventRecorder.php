<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Security;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;

/**
 * Writes security events to their own log channel and counts them.
 *
 * Give it the structured logger itself, never the rate-limited one: a
 * security event is not dropped to save volume (ASVS 5.0 16.3). The provider
 * wires a `security` channel that accepts Info and above whatever the
 * application's log level. The context carries the vocabulary string under
 * `event`, which log processors and SIEM rules key on (16.2.4); enrichment
 * adds the request and trace IDs (16.2.1).
 *
 * Preconditions: the logger is not rate-limited or sampled.
 *
 * Thread-safety: stateless; the logger and the collector keep their own
 * rules.
 *
 * Side effects: one log line and one increment of
 * `security_events_total{event}` per event.
 *
 * Example: `$recorder->record(SecurityEvent::authzFail($userId, 'orders/42'));`
 *
 * References: ASVS 5.0 V16.3; ADR-018.
 *
 * @api
 */
final readonly class SecurityEventRecorder
{
    public function __construct(
        private Logger $logger,
        private ?MetricCollector $metrics = null,
    ) {}

    public function record(SecurityEvent $event): void
    {
        $this->logger->log(level: $event->level, message: $event->description, context: ['event' => $event->vocabulary(), 'security' => true]);
        $this->metrics?->increment(name: 'security_events_total', value: 1.0, labels: ['event' => $event->type]);
    }
}
