<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Formatter;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Formats a log entry as one line of JSON, with Elastic Common Schema field
 * names where they exist (@timestamp, trace.id, span.id), so Elasticsearch
 * and Kibana ingest it without mapping work.
 *
 * The timestamp is UTC with microseconds; the context is encoded as given.
 *
 * Preconditions: the context is JSON-encodable, otherwise format() throws
 * JsonException (StructuredLogger swallows it with the handler's other
 * failures).
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `echo (new JsonFormatter())->format($entry);   // {"@timestamp":"…","level":"Info",…}`
 *
 * References: Elastic Common Schema; RFC 8259.
 *
 * @api
 */
final class JsonFormatter
{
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
            $data['context'] = $entry->context;
        }

        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function formatTimestamp(float $timestamp): string
    {
        $seconds = (int) $timestamp;
        $microseconds = (int) (($timestamp - (float) $seconds) * 1e6);

        return gmdate('Y-m-d\TH:i:s', $seconds) . sprintf('.%06dZ', $microseconds);
    }
}
