<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Observability\Core\Metrics\MetricDescriptor;

/**
 * One Prometheus text 0.0.4 or OpenMetrics 1.0 exposition under construction.
 *
 * PrometheusExporter creates one per render(): each family gets its # HELP,
 * # UNIT (OpenMetrics only, when the family name ends with the unit) and
 * # TYPE lines once, before its first sample; OpenMetrics ends with # EOF.
 *
 * Preconditions: all samples of a family are written right after its
 * family() call, since both formats forbid interleaving families.
 *
 * Thread-safety: single use, by the render() that created it.
 *
 * Side effects: none outside the instance.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\ExpositionWriter;
 *
 * $writer = new ExpositionWriter(openMetrics: false);
 * $writer->family('http_requests_total', 'counter', 'http.requests');
 * $writer->sample('http_requests_total 3');
 *
 * assert($writer->text() === "# TYPE http_requests_total counter\nhttp_requests_total 3\n");
 * ```
 *
 * References: Prometheus exposition formats; OpenMetrics 1.0 §4.1; ADR-010.
 *
 * @api
 */
final class ExpositionWriter
{
    /** @var list<string> */
    private array $lines = [];

    /** @var array<string, true> */
    private array $families = [];

    /** @param array<string, MetricDescriptor> $descriptors keyed by metric name */
    public function __construct(
        private readonly bool $openMetrics,
        private readonly array $descriptors = [],
    ) {}

    public function family(string $family, string $type, string $metricName): void
    {
        if (isset($this->families[$family])) {
            return;
        }
        $this->families[$family] = true;

        $descriptor = $this->descriptors[$metricName] ?? null;
        if ($descriptor !== null && $descriptor->description !== '') {
            $this->lines[] = "# HELP {$family} " . $this->escapeHelp($descriptor->description);
        }
        if ($this->openMetrics && $descriptor !== null && $descriptor->unit !== '' && str_ends_with($family, '_' . $descriptor->unit)) {
            $this->lines[] = "# UNIT {$family} {$descriptor->unit}";
        }
        $this->lines[] = "# TYPE {$family} {$type}";
    }

    public function sample(string $line): void
    {
        $this->lines[] = $line;
    }

    public function text(): string
    {
        $lines = $this->openMetrics ? [...$this->lines, '# EOF'] : $this->lines;

        return $lines === [] ? '' : implode("\n", $lines) . "\n";
    }

    private function escapeHelp(string $text): string
    {
        $escaped = str_replace(search: ['\\', "\n"], replace: ['\\\\', '\\n'], subject: $text);

        return $this->openMetrics ? str_replace(search: '"', replace: '\\"', subject: $escaped) : $escaped;
    }
}
