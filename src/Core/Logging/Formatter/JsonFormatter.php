<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Formatter;

use KaririCode\Observability\Core\Redaction\RedactionPass;
use KaririCode\Observability\Core\Redaction\Redactor;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Formats a log entry as one line of JSON, with Elastic Common Schema field
 * names where they exist (@timestamp, trace.id, span.id), so Elasticsearch
 * and Kibana ingest it without mapping work.
 *
 * The timestamp is UTC with microseconds; the context is encoded as given,
 * with U+FFFD for each invalid UTF-8 sequence. An exception, which has no
 * JSON form of its own, is written with its class, message, code, file,
 * line, calls and previous exception, and masked as RedactionProcessor
 * masks: that processor leaves it as it is, so that a handler can use it.
 * What JSON cannot hold is named (`[resource (stream)]`, `INF`), and so is
 * an object that refers back to itself or cannot be read.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none of its own; jsonSerialize() and property hooks run.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Order placed', ['order_id' => 42], timestamp: 0.0);
 *
 * $line = (new JsonFormatter())->format($entry);
 *
 * assert(str_starts_with($line, '{"@timestamp":"1970-01-01T00:00:00.000000Z","level":"Info"'));
 * assert(json_decode($line, true)['context'] === ['order_id' => 42]);
 * ```
 *
 * References: Elastic Common Schema; RFC 8259.
 *
 * @api
 */
final class JsonFormatter
{
    private readonly Redactor $redactor;

    /** @param array<non-empty-string, string> $extraPatterns regex → replacement pairs for the text of exceptions, those of your RedactionProcessor */
    public function __construct(array $extraPatterns = [])
    {
        $this->redactor = new Redactor($extraPatterns);
    }

    public function format(LogEntry $entry): string
    {
        $data = [
            '@timestamp' => $this->formatTimestamp($entry->timestamp),
            'level'      => $entry->level->name,
            'message'    => $entry->message,
            'channel'    => $entry->channel,
        ];

        if ($entry->traceId !== null) {
            $data['trace.id'] = $entry->traceId;
        }

        if ($entry->spanId !== null) {
            $data['span.id'] = $entry->spanId;
        }

        if ($entry->context !== []) {
            $data['context'] = new RedactionPass($this->redactor, asData: true)->fields($entry->context);
        }

        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private function formatTimestamp(float $timestamp): string
    {
        $seconds = (int) $timestamp;
        $microseconds = (int) (($timestamp - (float) $seconds) * 1e6);

        return gmdate('Y-m-d\TH:i:s', $seconds) . sprintf('.%06dZ', $microseconds);
    }
}
