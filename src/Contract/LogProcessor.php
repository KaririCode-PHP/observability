<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Enriches, rewrites or drops a log entry before any handler sees it.
 *
 * Processors form a chain applied in registration order; returning null
 * drops the entry, and no later processor or handler receives it. Trace
 * correlation (ContextEnrichmentProcessor) and redaction
 * (RedactionProcessor) are processors, so they apply to every handler. When
 * one throws, StructuredLogger writes the entry without its message and
 * context.
 *
 * Preconditions: none; the entry may carry any context.
 *
 * Thread-safety: a processor keeps no per-entry state between calls.
 *
 * Side effects: none beyond the entry it returns.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Contract\LogProcessor;
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $tenant = new class implements LogProcessor {
 *     public function process(LogEntry $entry): ?LogEntry
 *     {
 *         return $entry->level === LogLevel::Debug ? null : $entry;   // null drops it
 *     }
 * };
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger();
 * $logger->addProcessor($tenant);
 * $logger->addHandler($handler);
 * $logger->debug('cart recalculated');
 * $logger->info('order placed');
 *
 * assert(count($handler->captured()) === 1);
 * ```
 *
 * References: ADR-001, ADR-017; SPEC-001 §7.
 *
 * @api
 */
interface LogProcessor
{
    /** Return the (possibly modified) entry, or null to drop it. */
    public function process(LogEntry $entry): ?LogEntry;
}
