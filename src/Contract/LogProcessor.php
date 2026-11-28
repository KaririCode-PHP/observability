<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Transforms or filters a log entry before it reaches handlers.
 *
 * Processors form a chain: each receives the entry, may enrich it,
 * modify it, or return null to drop it entirely. Applied in
 * registration order before any handler is invoked.
 */
interface LogProcessor
{
    /** Return the (possibly modified) entry, or null to drop it. */
    public function process(LogEntry $entry): ?LogEntry;
}
