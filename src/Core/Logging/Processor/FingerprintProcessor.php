<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Processor;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Adds a `log.fingerprint` to the context: an MD5 of the level and the
 * message with UUIDs and numbers replaced by placeholders, so backends
 * such as Sentry or Elastic group similar lines into one issue.
 *
 * Preconditions: none; the fingerprint is a grouping key, not a security
 * digest.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; it returns a new LogEntry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Processor\FingerprintProcessor;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $processor = new FingerprintProcessor();
 *
 * $first = $processor->process(LogEntry::create(LogLevel::Error, 'Order 1001 failed'));
 * $second = $processor->process(LogEntry::create(LogLevel::Error, 'Order 2002 failed'));
 *
 * assert($first->context['log.fingerprint'] === $second->context['log.fingerprint']);
 * ```
 *
 * References: SPEC-001 §7.
 *
 * @api
 */
final class FingerprintProcessor implements LogProcessor
{
    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $normalized = preg_replace(pattern: [
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', // UUIDs
            '/\b\d+\b/',                                                               // Numbers
            '/\s+/',                                                                   // Whitespace
        ], replacement: ['<UUID>', '<N>', ' '], subject: $entry->message) ?? $entry->message;

        $fingerprint = md5($entry->level->name . ':' . trim($normalized));

        return new LogEntry(
            level: $entry->level,
            message: $entry->message,
            context: array_merge($entry->context, ['log.fingerprint' => $fingerprint]),
            timestamp: $entry->timestamp,
            traceId: $entry->traceId,
            spanId: $entry->spanId,
            channel: $entry->channel,
        );
    }
}
