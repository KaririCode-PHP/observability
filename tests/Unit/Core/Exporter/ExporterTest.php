<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\AsyncBatchExporter;
use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\MetricType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class ExporterTest extends TestCase
{
    // ── AsyncBatchExporter ───────────────────────────────────────────────

    #[Test]
    public function asyncBatchExporterBuffersUntilThreshold(): void
    {
        $inner = new NullExporter();
        $exporter = new AsyncBatchExporter($inner, batchSize: 3);

        $exporter->export(['a']);
        $exporter->export(['b']);
        $this->assertSame(0, $inner->exportCount());

        $exporter->export(['c']); // Triggers flush
        $this->assertSame(1, $inner->exportCount());
        $this->assertSame(0, $exporter->pendingCount());
    }

    #[Test]
    public function asyncBatchExporterManualFlush(): void
    {
        $inner = new NullExporter();
        $exporter = new AsyncBatchExporter($inner, batchSize: 100);

        $exporter->export(['item']);
        $this->assertSame(1, $exporter->pendingCount());

        $exporter->flush();
        $this->assertSame(1, $inner->exportCount());
        $this->assertSame(0, $exporter->pendingCount());
    }

    #[Test]
    public function asyncBatchExporterEmptyFlush(): void
    {
        $inner = new NullExporter();
        $exporter = new AsyncBatchExporter($inner, batchSize: 100);

        $this->assertTrue($exporter->flush());
        $this->assertSame(0, $inner->exportCount());
    }

    #[Test]
    public function asyncBatchExporterShutdownDrainsBuffer(): void
    {
        $inner = new NullExporter();
        $exporter = new AsyncBatchExporter($inner, batchSize: 100);

        $exporter->export(['a', 'b', 'c']);
        $exporter->shutdown();
        $this->assertSame(1, $inner->exportCount());
    }

    #[Test]
    public function asyncBatchExporterRetriesOnFailure(): void
    {
        $failingExporter = new class implements \KaririCode\Observability\Contract\Exporter {
            public int $attempts = 0;

            public function export(array $items): bool
            {
                $this->attempts++;
                if ($this->attempts <= 2) {
                    return false;
                }
                return true;
            }

            public function flush(): bool
            {
                return true;
            }

            public function shutdown(): void {}
        };

        $waits = [];
        $exporter = new AsyncBatchExporter(
            $failingExporter,
            batchSize: 1,
            retryPolicy: new ExponentialBackoffPolicy(maxRetries: 3, baseDelayMs: 100, randomizer: new Randomizer(new Mt19937(7))),
            sleep: static function (int $milliseconds) use (&$waits): void {
                $waits[] = $milliseconds;
            },
        );
        $result = $exporter->export(['item']);

        $this->assertTrue($result);
        $this->assertSame(3, $failingExporter->attempts); // 1 initial + 2 retries
        $this->assertCount(2, $waits, 'The retrier waits between attempts, never after the last one');
        $this->assertGreaterThanOrEqual(75, $waits[0]);
        $this->assertLessThanOrEqual(125, $waits[0]);
        $this->assertGreaterThanOrEqual(150, $waits[1]);
        $this->assertLessThanOrEqual(250, $waits[1]);
        $this->assertSame(0, $exporter->droppedBatchCount());
    }

    // ── PrometheusExporter ───────────────────────────────────────────────

    #[Test]
    public function prometheusExporterRendersCounters(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('http_requests_total', 5.0, ['method' => 'GET']);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertStringContainsString('# TYPE http_requests_total counter', $output);
        $this->assertStringContainsString('http_requests_total{method="GET"} 5', $output);
    }

    #[Test]
    public function prometheusExporterRendersGauges(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('temperature', 23.5, ['room' => 'server']);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertStringContainsString('# TYPE temperature gauge', $output);
        $this->assertStringContainsString('temperature{room="server"} 23.5', $output);
    }

    #[Test]
    public function prometheusExporterRendersHistograms(): void
    {
        $registry = new MetricRegistry([0.1, 0.5, 1.0]);
        $registry->histogram('http_duration', 0.3);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertStringContainsString('# TYPE http_duration histogram', $output);
        $this->assertStringContainsString('http_duration_bucket{le="0.1"} 0', $output);
        $this->assertStringContainsString('http_duration_bucket{le="0.5"} 1', $output);
        $this->assertStringContainsString('http_duration_bucket{le="+Inf"} 1', $output);
        $this->assertStringContainsString('http_duration_sum 0.3', $output);
        $this->assertStringContainsString('http_duration_count 1', $output);
    }

    #[Test]
    public function prometheusExporterRendersHelpFromDescriptor(): void
    {
        $registry = new MetricRegistry();
        $registry->describe(new MetricDescriptor('http_requests_total', MetricType::Counter, 'Total HTTP requests', 'requests'));
        $registry->increment('http_requests_total', 1.0);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertStringContainsString('# HELP http_requests_total Total HTTP requests', $output);
        $this->assertStringNotContainsString('# UNIT', $output); // UNIT exists only in OpenMetrics
    }

    #[Test]
    public function prometheusExporterRendersExemplar(): void
    {
        $registry = new MetricRegistry();
        $exemplar = new Exemplar('abc123', 'def456', 42.0, 1234567890.0);
        $registry->incrementWithExemplar('http_requests_total', 1.0, ['method' => 'POST'], $exemplar);

        $exporter = new PrometheusExporter($registry, openMetrics: true);
        $output = $exporter->render();

        $this->assertStringContainsString('trace_id="abc123"', $output);
        $this->assertStringContainsString('span_id="def456"', $output);
    }

    #[Test]
    public function prometheusExporterEscapesLabelValues(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('test_metric', 1.0, ['path' => '/api/"v1"']);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertStringContainsString('path="/api/\\"v1\\""', $output);
    }

    #[Test]
    public function prometheusExporterNoDuplicateTypeLines(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', 1.0, ['method' => 'GET']);
        $registry->increment('requests', 2.0, ['method' => 'POST']);

        $exporter = new PrometheusExporter($registry);
        $output = $exporter->render();

        $this->assertSame(1, substr_count($output, '# TYPE requests counter'));
    }
}
