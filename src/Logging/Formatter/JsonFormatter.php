<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging\Formatter;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Formats LogEntry as a single-line JSON string for machine parsing.
 *
 * Output follows the Elastic Common Schema (ECS) field naming convention
 * where practical, enabling zero-config ingestion in Elasticsearch/Kibana.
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
