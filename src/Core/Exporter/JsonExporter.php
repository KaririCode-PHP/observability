<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Exception\ExportStreamUnavailableException;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Writes spans and log entries as newline-delimited JSON to a stream, for backends that
 * ingest log-shaped records (Elasticsearch, Loki, a custom pipeline).
 *
 * A Span becomes one object with its ids, timing, attributes, events
 * and status; a LogEntry is written as JsonFormatter does; any other item
 * as json_encode() renders it. Invalid UTF-8 becomes U+FFFD. An item that
 * has no JSON form leaves a line with `export_error`, the class of the
 * failure, in its place, and the other items of the batch are written.
 *
 * Preconditions: the output URI is a writable stream (php://stderr by
 * default, a file path, php://stdout).
 *
 * Thread-safety: writes go to one stream per instance; concurrent writers
 * to the same file should each use their own exporter.
 *
 * Side effects: opens the stream on first export, writes one line per
 * item; shutdown() closes it unless it is stderr.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\JsonExporter;
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $file = sys_get_temp_dir() . '/spans-' . getmypid() . '.ndjson';
 * $span = new Span(SpanContext::create(), 'db.query', SpanKind::Client);
 * $span->end();
 *
 * $exporter = new JsonExporter($file);
 * $exporter->export([$span]);
 * $exporter->shutdown();
 *
 * assert(json_decode((string) file_get_contents($file), true)['name'] === 'db.query');
 * unlink($file);
 * ```
 *
 * References: ADR-003; JSON Lines (jsonlines.org).
 *
 * @api
 */
final class JsonExporter implements Exporter
{
    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /** @var resource|null */
    private mixed $stream = null;

    public function __construct(
        private readonly string $outputUri = 'php://stderr',
    ) {}

    #[\Override]
    public function export(array $items): bool
    {
        $stream = $this->ensureStream();

        foreach ($items as $item) {
            fwrite($stream, $this->line($item) . "\n");
        }

        return true;
    }

    #[\Override]
    public function flush(): bool
    {
        if ($this->stream !== null) {
            fflush($this->stream);
        }
        return true;
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();
        if ($this->stream !== null && $this->outputUri !== 'php://stderr') {
            $stream = $this->stream;
            $this->stream = null;
            fclose($stream);
        }
    }

    private function line(mixed $item): string
    {
        try {
            return match (true) {
                $item instanceof Span     => $this->formatSpan($item),
                $item instanceof LogEntry => new JsonFormatter()->format($item),
                default                   => json_encode($item, self::JSON_FLAGS),
            };
        } catch (\Throwable $failure) {
            // Its message may repeat the data that was not redacted: only the class is written.
            return json_encode(['export_error' => get_debug_type($failure), 'item' => get_debug_type($item)], self::JSON_FLAGS);
        }
    }

    private function formatSpan(Span $span): string
    {
        $data = [
            'trace_id'     => $span->traceId,
            'span_id'      => $span->spanId,
            'parent_id'    => $span->parentSpanId,
            'name'         => $span->name,
            'kind'         => $span->kind->name,
            'status'       => $span->status->name,
            'start_ns'     => $span->startNano,
            'end_ns'       => $span->endNano,
            'duration_ns'  => $span->durationNanoseconds(),
            'attributes'   => $span->attributes,
            'events'       => $span->events,
        ];

        return json_encode($data, self::JSON_FLAGS);
    }

    /** @return resource */
    private function ensureStream(): mixed
    {
        if ($this->stream === null) {
            $stream = @fopen($this->outputUri, 'a');
            if ($stream === false) {
                throw ExportStreamUnavailableException::cannotOpen();
            }
            $this->stream = $stream;
        }
        return $this->stream;
    }
}
