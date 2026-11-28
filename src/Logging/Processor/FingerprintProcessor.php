<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging\Processor;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Groups similar log entries by computing a stable fingerprint.
 *
 * Strips numeric values and UUIDs from the message to produce
 * a grouping key. Backends like Sentry and Elastic use this
 * to aggregate log events into issue groups.
 */
final class FingerprintProcessor implements LogProcessor
{
    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $normalized = preg_replace([
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', // UUIDs
            '/\b\d+\b/',                                                               // Numbers
            '/\s+/',                                                                   // Whitespace
        ], ['<UUID>', '<N>', ' '], $entry->message) ?? $entry->message;

        $fingerprint = md5($entry->level->name . ':' . trim($normalized));

        return new LogEntry(
            $entry->level,
            $entry->message,
            array_merge($entry->context, ['log.fingerprint' => $fingerprint]),
            $entry->timestamp,
            $entry->traceId,
            $entry->spanId,
            $entry->channel,
        );
    }
}
