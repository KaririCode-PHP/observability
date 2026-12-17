<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\MetricType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Byte-exact exposition in both formats: HELP/UNIT/TYPE once per family,
 * OpenMetrics counter suffix and exemplars, label and help escaping.
 */
final class ExpositionFormatTest extends TestCase
{
    #[Test]
    public function openMetricsExpositionIsByteExact(): void
    {
        self::assertSame(<<<'TEXT'
            # TYPE jobs counter
            jobs_total{q="a"} 2 # {trace_id="4bf92f3577b34da6a3ce929d0e0e4736",span_id="00f067aa0ba902b7"} 0.5 1700000000.5
            # TYPE queue_depth gauge
            queue_depth{q="a\"b\\c\nd"} 7
            # HELP rpc_seconds RPC \"latency\"\\nper call
            # UNIT rpc_seconds seconds
            # TYPE rpc_seconds histogram
            rpc_seconds_bucket{m="get",le="0.1"} 0
            rpc_seconds_bucket{m="get",le="1"} 1 # {trace_id="4bf92f3577b34da6a3ce929d0e0e4736",span_id="00f067aa0ba902b7"} 0.5 1700000000.5
            rpc_seconds_bucket{m="get",le="+Inf"} 1 # {trace_id="4bf92f3577b34da6a3ce929d0e0e4736",span_id="00f067aa0ba902b7"} 0.5 1700000000.5
            rpc_seconds_sum{m="get"} 0.5
            rpc_seconds_count{m="get"} 1
            # EOF

            TEXT, new PrometheusExporter($this->registry(), openMetrics: true)->render());
    }

    #[Test]
    public function textExpositionIsByteExact(): void
    {
        self::assertSame(<<<'TEXT'
            # TYPE jobs counter
            jobs{q="a"} 2
            # TYPE queue_depth gauge
            queue_depth{q="a\"b\\c\nd"} 7
            # HELP rpc_seconds RPC "latency"\\nper call
            # TYPE rpc_seconds histogram
            rpc_seconds_bucket{m="get",le="0.1"} 0
            rpc_seconds_bucket{m="get",le="1"} 1
            rpc_seconds_bucket{m="get",le="+Inf"} 1
            rpc_seconds_sum{m="get"} 0.5
            rpc_seconds_count{m="get"} 1

            TEXT, new PrometheusExporter($this->registry())->render());
    }

    private function registry(): MetricRegistry
    {
        $registry = new MetricRegistry([0.1, 1.0]);
        $exemplar = Exemplar::fromContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 0.5, new FrozenClock(startNanos: 1_700_000_000_500_000_000)) ?? self::fail('An exemplar was expected');
        $registry->describe(new MetricDescriptor('rpc_seconds', MetricType::Histogram, 'RPC "latency"\nper call', 'seconds'));
        $registry->histogramWithExemplar('rpc_seconds', 0.5, ['m' => 'get'], $exemplar);
        $registry->incrementWithExemplar('jobs', 2.0, ['q' => 'a'], $exemplar);
        $registry->gauge('queue.depth', 7.0, ['q' => "a\"b\\c\nd"]);

        return $registry;
    }
}
