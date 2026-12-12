<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

/**
 * Published after an export cycle: which exporter, how many items, whether
 * the backend took them and how long it took — exporter health and
 * backpressure, seen from outside the package.
 *
 * ObservabilityEventPublisher::onExportCompleted() builds it; nothing in
 * the export chain depends on a listener.
 *
 * Preconditions: none; the duration is in milliseconds.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $dispatcher->addListener(ExportCompletedEvent::class, static fn(ExportCompletedEvent $e) => $e->success || $alerts->exportFailed($e->exporterClass));
 *
 * References: ADR-007; PSR-14.
 *
 * @api
 */
final readonly class ExportCompletedEvent
{
    public function __construct(
        public string $exporterClass,
        public int $itemCount,
        public bool $success,
        public float $durationMs,
    ) {}
}
