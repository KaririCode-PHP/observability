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
 * ```php
 * use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
 * use KaririCode\Observability\Event\ExportCompletedEvent;
 * use KaririCode\Observability\Integration\ObservabilityEventPublisher;
 *
 * $failed = [];
 * $publisher = new ObservabilityEventPublisher(function (object $event) use (&$failed): void {
 *     if ($event instanceof ExportCompletedEvent && !$event->success) {
 *         $failed[] = $event->exporterClass;
 *     }
 * });
 *
 * $publisher->onExportCompleted(OtlpJsonExporter::class, 512, false, 1000.0);
 *
 * assert($failed === [OtlpJsonExporter::class]);
 * ```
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
