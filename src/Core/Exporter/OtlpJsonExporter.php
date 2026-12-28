<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\PackageVersion;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\ValueObject\Resource;

/**
 * Exports spans as OTLP/HTTP+JSON to any OpenTelemetry-compatible backend
 * (OpenTelemetry Collector, Grafana Tempo, Jaeger, Datadog, New Relic).
 *
 * Encoding follows the OTLP JSON mapping: trace/span IDs as lowercase hex,
 * 64-bit integers (timestamps, intValue) as decimal strings, enums as
 * integers. Timestamps come from the epoch-anchored span clock, as the
 * `*_time_unix_nano` fields require.
 *
 * Transport uses PHP streams (no ext-curl), or the closure withTransport()
 * gives it, such as HttpClientTransport over the application's PSR-18 client
 * (ADR-023). Only HTTP 2xx counts as success,
 * and redirects are not followed: replaying a POST as GET would silently
 * discard the payload.
 *
 * Preconditions: the endpoint is the full traces URL (…/v1/traces);
 * headers carry what the backend needs to authenticate. Items that are not
 * spans are skipped.
 *
 * Thread-safety: stateless between calls; buffering belongs to
 * BatchExporter, which wraps it.
 *
 * Side effects: one HTTP POST per export() with spans, bounded by
 * timeoutMs.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $sent = [];
 * $otlp = (new OtlpJsonExporter('https://otel.internal:4318/v1/traces'))->withTransport(
 *     function (string $url, string $body, array $headers, int $timeoutMs) use (&$sent): bool {
 *         $sent[] = json_decode($body, true);
 *         return true;
 *     },
 * );
 * $span = new Span(SpanContext::create(), 'checkout', SpanKind::Server);
 * $span->end();
 *
 * assert($otlp->export([$span]));
 * assert($sent[0]['resourceSpans'][0]['scopeSpans'][0]['spans'][0]['name'] === 'checkout');
 * ```
 *
 * References: ADR-003, ADR-010; OTLP specification, OTLP/HTTP
 * (https://opentelemetry.io/docs/specs/otlp/#otlphttp).
 *
 * @api
 */
final class OtlpJsonExporter implements Exporter
{
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /** @var (\Closure(string, string, array<string, string>, int): bool)|null */
    private ?\Closure $transport = null;

    /** @param array<string, string> $headers Extra headers (auth tokens, tenant IDs) */
    public function __construct(
        private readonly string $endpoint,
        private readonly ?Resource $resource = null,
        private readonly int $timeoutMs = 10_000,
        private readonly array $headers = [],
    ) {}

    /**
     * The same exporter, sending through $transport in place of the
     * PHP-stream request (ADR-023).
     *
     * @param \Closure(string, string, array<string, string>, int): bool $transport sends the payload to the endpoint with the headers (Content-Type included) within the timeout in milliseconds, and answers whether the backend took it
     */
    public function withTransport(\Closure $transport): self
    {
        $exporter = clone $this;
        $exporter->transport = $transport;

        return $exporter;
    }

    #[\Override]
    public function export(array $items): bool
    {
        if ($this->filterSpans($items) === []) {
            return true;
        }

        try {
            $payload = $this->encode($items);
        } catch (\JsonException) {
            return false;
        }

        return $this->send($payload);
    }

    /**
     * Encodes spans as an OTLP `ExportTraceServiceRequest` JSON document.
     *
     * Public so the exact wire format can be inspected in tests and logs.
     *
     * @param array<mixed> $items Non-span items are ignored
     *
     * @throws \JsonException
     */
    public function encode(array $items): string
    {
        $spans = [];

        foreach ($this->filterSpans($items) as $span) {
            $spans[] = [
                'traceId'           => $span->traceId,
                'spanId'            => $span->spanId,
                'parentSpanId'      => $span->parentSpanId ?? '',
                'name'              => $span->name,
                'kind'              => self::kindCode($span->kind),
                'startTimeUnixNano' => (string) $span->startNano,
                'endTimeUnixNano'   => (string) $span->endNano,
                'attributes'        => self::mapAttributes($span->attributes),
                'events'            => self::mapEvents($span->events),
                'status'            => self::mapStatus($span),
            ];
        }

        return json_encode([
            'resourceSpans' => [[
                'resource'   => ['attributes' => self::mapAttributes($this->resource?->toAttributes() ?? [])],
                'scopeSpans' => [[
                    'scope' => ['name' => 'kariricode-observability', 'version' => PackageVersion::CURRENT],
                    'spans' => $spans,
                ]],
            ]],
        ], self::JSON_FLAGS);
    }

    #[\Override]
    public function flush(): bool
    {
        return true; // Stateless — buffering belongs to BatchExporter
    }

    #[\Override]
    public function shutdown(): void {}

    // ── Mapping ──────────────────────────────────────────────────────────

    private static function kindCode(SpanKind $kind): int
    {
        return match ($kind) {
            SpanKind::Internal => 1,
            SpanKind::Server   => 2,
            SpanKind::Client   => 3,
            SpanKind::Producer => 4,
            SpanKind::Consumer => 5,
        };
    }

    /** @return array{code: int, message?: string} */
    private static function mapStatus(Span $span): array
    {
        return match ($span->status) {
            SpanStatus::Unset => ['code' => 0],
            SpanStatus::Ok    => ['code' => 1],
            SpanStatus::Error => ['code' => 2, 'message' => $span->statusDescription],
        };
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     * @return list<array{key: string, value: array<string, string|float|bool>}>
     */
    private static function mapAttributes(array $attributes): array
    {
        $mapped = [];

        foreach ($attributes as $key => $value) {
            $mapped[] = [
                'key'   => "{$key}", // numeric-string keys arrive as ints
                'value' => match (true) {
                    is_int($value)   => ['intValue' => (string) $value],
                    is_float($value) => ['doubleValue' => $value],
                    is_bool($value)  => ['boolValue' => $value],
                    default          => ['stringValue' => $value],
                },
            ];
        }

        return $mapped;
    }

    /**
     * @param list<array{name: string, timestamp: int, attributes: array<string, string|int|float|bool>}> $events
     * @return list<array{name: string, timeUnixNano: string, attributes: list<array{key: string, value: array<string, string|float|bool>}>}>
     */
    private static function mapEvents(array $events): array
    {
        return array_map(static fn(array $event): array => [
            'name'         => $event['name'],
            'timeUnixNano' => (string) $event['timestamp'],
            'attributes'   => self::mapAttributes($event['attributes']),
        ], $events);
    }

    // ── HTTP Transport ───────────────────────────────────────────────────

    private function send(string $payload): bool
    {
        $requestHeaders = ['Content-Type' => 'application/json'] + $this->headers;

        if ($this->transport !== null) {
            return ($this->transport)($this->endpoint, $payload, $requestHeaders, $this->timeoutMs);
        }

        $headerLines = [];
        foreach ($requestHeaders as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $context = stream_context_create([
            'http' => [
                'method'          => 'POST',
                'header'          => implode("\r\n", $headerLines),
                'content'         => $payload,
                'timeout'         => $this->timeoutMs / 1000,
                'ignore_errors'   => true,
                'follow_location' => 0,
            ],
        ]);

        if (@file_get_contents(filename: $this->endpoint, use_include_path: false, context: $context) === false) {
            return false;
        }

        // PHP 8.4: explicit accessor instead of the magic $http_response_header
        // After a redirect the array holds every response: the last status line is the final one
        /** @var list<string> $headers Psalm's stubs give http_get_last_response_headers() no element type (E-077) */
        $headers = http_get_last_response_headers() ?? [];
        $statusLine = '';
        foreach ($headers as $line) {
            if (str_starts_with($line, 'HTTP/')) {
                $statusLine = $line;
            }
        }

        return preg_match('#^HTTP/\S+\s+2\d\d\b#', $statusLine) === 1;
    }

    /**
     * @param array<mixed> $items
     * @return list<Span>
     */
    private function filterSpans(array $items): array
    {
        return array_values(array_filter(
            $items,
            static fn(mixed $item): bool => $item instanceof Span,
        ));
    }
}
