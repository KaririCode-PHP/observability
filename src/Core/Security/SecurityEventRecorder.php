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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\Security\SecurityEvent;
 * use KaririCode\Observability\Core\Security\SecurityEventRecorder;
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger(channel: 'security');
 * $logger->addHandler($handler);
 * $metrics = new MetricRegistry();
 *
 * (new SecurityEventRecorder($logger, $metrics))->record(SecurityEvent::authnLoginFail('joebob1'));
 *
 * assert($handler->captured()[0]->context['event'] === 'authn_login_fail:joebob1');
 * assert(isset($metrics->collect()->counters['security_events_total{event=authn_login_fail}']));
 * ```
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
