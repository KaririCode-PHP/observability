<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\Metric\Gauge;
use KaririCode\Observability\Core\Metrics\Metric\Histogram;
use KaririCode\Observability\Core\Metrics\MetricRegistry;

/**
 * Renders metrics for scraping in one of two wire formats.
 *
 * - Prometheus text 0.0.4 (default) — accepted by every Prometheus server.
 *   It has no exemplars and no `# UNIT`; an exemplar suffix on a sample
 *   line makes the whole scrape fail to parse.
 * - OpenMetrics 1.0 (`openMetrics: true`) — exemplars, `# UNIT`, `_total`
 *   counter samples and the mandatory `# EOF`. Serve it with contentType()
 *   so the server negotiates the right parser.
 *
 * Names are sanitized at exposition time (`http.server.requests` →
 * `http_server_requests`), per the OpenTelemetry → Prometheus
 * compatibility rules. Samples are grouped per metric family, since both
 * formats forbid interleaving families.
 *
 * Preconditions: with an output path, its directory is writable; without
 * one, export() does nothing and the host serves render() itself.
 *
 * Thread-safety: render() reads a snapshot of the collector; the file is
 * replaced atomically (temporary file, then rename), so a reader never
 * sees half a scrape.
 *
 * Side effects: export() and flush() write the output file when a path is
 * set.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\PrometheusExporter;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * $metrics = new MetricRegistry();
 * $metrics->increment('jobs', 3, ['queue' => 'mail']);
 *
 * $exporter = new PrometheusExporter($metrics, openMetrics: true);
 *
 * assert(str_starts_with($exporter->contentType(), 'application/openmetrics-text'));
 * assert(str_contains($exporter->render(), 'jobs_total{queue="mail"} 3'));
 * ```
 *
 * References: ADR-010; Prometheus exposition formats; OpenMetrics 1.0;
 * OpenTelemetry Prometheus compatibility.
 *
 * @api
 */
final class PrometheusExporter implements Exporter
{
    private const string TEXT_CONTENT_TYPE = 'text/plain; version=0.0.4; charset=utf-8';
    private const string OPENMETRICS_CONTENT_TYPE = 'application/openmetrics-text; version=1.0.0; charset=utf-8';

    public function __construct(
        private readonly MetricCollector $collector,
        private readonly ?string $outputPath = null,
        private readonly bool $openMetrics = false,
    ) {}

    /**
     * Writes to $outputPath (node_exporter textfile collector) through a
     * temp file + rename, so a scrape never reads a half-written file.
     */
    #[\Override]
    public function export(array $items): bool
    {
        if ($this->outputPath === null) {
            return true;
        }

        $temporary = $this->outputPath . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents(filename: $temporary, data: $this->render(), flags: LOCK_EX) === false) {
            return false;
        }

        return @rename($temporary, $this->outputPath);
    }

    #[\Override]
    public function flush(): bool
    {
        return $this->export([]);
    }

    #[\Override]
    public function shutdown(): void
    {
        $this->flush();
    }

    public function contentType(): string
    {
        return $this->openMetrics ? self::OPENMETRICS_CONTENT_TYPE : self::TEXT_CONTENT_TYPE;
    }

    public function render(): string
    {
        $snapshot = $this->collector->collect();
        $writer = new ExpositionWriter(
            $this->openMetrics,
            $this->collector instanceof MetricRegistry ? $this->collector->descriptors() : [],
        );

        foreach (self::byName($snapshot->counters) as $counter) {
            $this->writeCounter($writer, $counter);
        }
        foreach (self::byName($snapshot->gauges) as $gauge) {
            $name = self::metricName($gauge->name);
            $writer->family(family: $name, type: 'gauge', metricName: $gauge->name);
            $writer->sample($name . self::formatLabels($gauge->labels) . ' ' . self::number($gauge->value()));
        }
        foreach (self::byName($snapshot->histograms) as $histogram) {
            $this->writeHistogram($writer, $histogram);
        }

        return $writer->text();
    }

    private function writeCounter(ExpositionWriter $writer, Counter $counter): void
    {
        $name = self::metricName($counter->name);
        $family = $this->openMetrics ? self::counterFamily($name) : $name;
        $writer->family(family: $family, type: 'counter', metricName: $counter->name);

        $line = ($this->openMetrics ? $family . '_total' : $name) . self::formatLabels($counter->labels) . ' ' . self::number($counter->value());
        $exemplar = $counter->exemplar();
        $writer->sample($this->openMetrics && $exemplar !== null ? $line . ' ' . self::formatExemplar($exemplar) : $line);
    }

    private function writeHistogram(ExpositionWriter $writer, Histogram $histogram): void
    {
        $name = self::metricName($histogram->name);
        $writer->family(family: $name, type: 'histogram', metricName: $histogram->name);
        $exemplars = $histogram->bucketExemplars();

        foreach ($histogram->buckets() as $boundary => $count) {
            $line = $name . '_bucket' . self::formatLabels($histogram->labels + ['le' => (string) $boundary]) . ' ' . $count;
            $exemplar = $exemplars[$boundary] ?? null;
            $writer->sample($this->openMetrics && $exemplar !== null ? $line . ' ' . self::formatExemplar($exemplar) : $line);
        }

        $labels = self::formatLabels($histogram->labels);
        $writer->sample("{$name}_sum{$labels} " . self::number($histogram->sum()));
        $writer->sample("{$name}_count{$labels} " . $histogram->count());
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * @template T of Counter|Gauge|Histogram
     * @param array<string, T> $series
     * @return list<T> ordered by name, so families are never interleaved
     */
    private static function byName(array $series): array
    {
        $sorted = array_values($series);
        usort($sorted, static fn(Counter|Gauge|Histogram $a, Counter|Gauge|Histogram $b): int => strcmp($a->name, $b->name));

        return $sorted;
    }

    private static function formatExemplar(Exemplar $exemplar): string
    {
        $line = sprintf(
            '# {trace_id="%s",span_id="%s"} %s',
            $exemplar->traceId,
            $exemplar->spanId,
            self::number($exemplar->value),
        );

        return $exemplar->timestamp > 0 ? $line . ' ' . self::number($exemplar->timestamp) : $line;
    }

    /** @param array<string, string> $labels */
    private static function formatLabels(array $labels): string
    {
        if ($labels === []) {
            return '';
        }

        $parts = [];
        foreach ($labels as $key => $value) {
            $escaped = str_replace(search: ['\\', '"', "\n"], replace: ['\\\\', '\\"', '\\n'], subject: $value);
            /** @psalm-suppress RedundantCastGivenDocblockType numeric-string keys become int keys at runtime, which Psalm does not model from the docblock's string keys (E-077) */
            $parts[] = self::labelName((string) $key) . '="' . $escaped . '"';
        }

        return '{' . implode(',', $parts) . '}';
    }

    private static function metricName(string $name): string
    {
        $sanitized = (string) preg_replace(pattern: '/[^a-zA-Z0-9_:]/', replacement: '_', subject: $name);

        return preg_match('/^[a-zA-Z_:]/', $sanitized) === 1 ? $sanitized : '_' . $sanitized;
    }

    private static function labelName(string $name): string
    {
        $sanitized = (string) preg_replace(pattern: '/[^a-zA-Z0-9_]/', replacement: '_', subject: $name);

        return preg_match('/^[a-zA-Z_]/', $sanitized) === 1 ? $sanitized : '_' . $sanitized;
    }

    private static function counterFamily(string $name): string
    {
        return str_ends_with($name, '_total') ? substr(string: $name, offset: 0, length: -6) : $name;
    }

    private static function number(int|float $value): string
    {
        if (is_float($value) && is_nan($value)) {
            return 'NaN';
        }
        if (is_float($value) && is_infinite($value)) {
            return $value > 0 ? '+Inf' : '-Inf';
        }

        return (string) $value;
    }
}
