<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\MetricType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Prometheus text 0.0.4 accepts [a-zA-Z_:][a-zA-Z0-9_:]* names and no
 * exemplars; OpenMetrics 1.0 adds exemplars, _total samples and # EOF.
 */
final class PrometheusExpositionTest extends TestCase
{
    #[Test]
    public function dottedNamesAreSanitized(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('http.server.requests', 1.0, ['http.method' => 'GET']);

        $output = new PrometheusExporter($registry)->render();

        self::assertStringContainsString('# TYPE http_server_requests counter', $output);
        self::assertStringContainsString('http_server_requests{http_method="GET"} 1', $output);
        self::assertStringNotContainsString('http.server', $output);
    }

    #[Test]
    public function textFormatHasNoExemplarsAndNoEofMarker(): void
    {
        $output = new PrometheusExporter($this->registryWithExemplar())->render();

        self::assertStringContainsString('http_requests_total{method="POST"} 1', $output);
        self::assertStringNotContainsString('trace_id=', $output);
        self::assertStringNotContainsString('# EOF', $output);
    }

    #[Test]
    public function openMetricsAddsTotalSuffixExemplarAndEof(): void
    {
        $exporter = new PrometheusExporter($this->registryWithExemplar(), openMetrics: true);
        $output = $exporter->render();

        self::assertStringContainsString('# TYPE http_requests counter', $output);
        self::assertStringContainsString('http_requests_total{method="POST"} 1 # {trace_id="abc123",span_id="def456"}', $output);
        self::assertStringEndsWith("# EOF\n", $output);
        self::assertStringStartsWith('application/openmetrics-text', $exporter->contentType());
    }

    #[Test]
    public function textFormatContentType(): void
    {
        self::assertSame(
            'text/plain; version=0.0.4; charset=utf-8',
            new PrometheusExporter(new MetricRegistry())->contentType(),
        );
    }

    #[Test]
    public function unitIsEmittedOnlyWhenTheFamilyNameCarriesIt(): void
    {
        $registry = new MetricRegistry();
        $registry->describe(new MetricDescriptor('request_duration_seconds', MetricType::Histogram, 'Request latency', 'seconds'));
        $registry->describe(new MetricDescriptor('queue_depth', MetricType::Gauge, 'Pending jobs', 'items'));
        $registry->histogram('request_duration_seconds', 0.2);
        $registry->gauge('queue_depth', 3.0);

        $openMetrics = new PrometheusExporter($registry, openMetrics: true)->render();
        $text = new PrometheusExporter($registry)->render();

        self::assertStringContainsString('# UNIT request_duration_seconds seconds', $openMetrics);
        self::assertStringNotContainsString('# UNIT queue_depth', $openMetrics);
        self::assertStringNotContainsString('# UNIT', $text);
    }

    #[Test]
    public function helpTextIsEscaped(): void
    {
        $registry = new MetricRegistry();
        $registry->describe(new MetricDescriptor('jobs', MetricType::Gauge, "line one\nline two \\ end"));
        $registry->gauge('jobs', 1.0);

        $output = new PrometheusExporter($registry)->render();

        self::assertStringContainsString('# HELP jobs line one\nline two \\\\ end', $output);
    }

    private function registryWithExemplar(): MetricRegistry
    {
        $registry = new MetricRegistry();
        $registry->incrementWithExemplar(
            'http_requests_total',
            1.0,
            ['method' => 'POST'],
            new Exemplar('abc123', 'def456', 42.0, 1234567890.0),
        );

        return $registry;
    }

    /** render() threw a TypeError for the first of them, and the scrape had no metrics at all. */
    #[Test]
    #[Group('fail-closed')]
    public function aLabelValueThatIsNotTextIsWrittenAsText(): void
    {
        $route = new class implements \Stringable {
            #[\Override]
            public function __toString(): string
            {
                return '/orders/{id}';
            }
        };
        $labels = ['cached' => true, 'none' => null, 'ratio' => 0.5, 'route' => $route, 'status' => 200];
        $registry = new MetricRegistry();
        /** @phpstan-ignore argument.type (what an application without static analysis passes) */
        $registry->increment('requests', labels: $labels);
        $registry->increment('requests', labels: ['cached' => '1', 'none' => '', 'ratio' => '0.5', 'route' => '/orders/{id}', 'status' => '200']);
        /** @phpstan-ignore argument.type */
        $registry->gauge('depth', 3.0, $labels);
        /** @phpstan-ignore argument.type */
        $registry->histogram('seconds', 0.2, $labels);

        $output = new PrometheusExporter($registry)->render();

        $written = '{cached="1",none="",ratio="0.5",route="/orders/{id}",status="200"}';
        self::assertStringContainsString("requests{$written} 2\n", $output, 'and it is the series of the same text');
        self::assertStringContainsString("depth{$written} 3\n", $output);
        self::assertStringContainsString("seconds_count{$written} 1\n", $output);
    }
}
