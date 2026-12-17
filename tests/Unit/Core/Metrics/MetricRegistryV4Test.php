<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Metrics;

use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\MetricType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MetricRegistryV4Test extends TestCase
{
    // ── MetricDescriptor ─────────────────────────────────────────────────

    #[Test]
    public function describeRegistersDescriptor(): void
    {
        $registry = new MetricRegistry();
        $desc = new MetricDescriptor('http_requests', MetricType::Counter, 'Total requests', 'req');
        $registry->describe($desc);

        $descriptors = $registry->descriptors();
        $this->assertArrayHasKey('http_requests', $descriptors);
        $this->assertSame('Total requests', $descriptors['http_requests']->description);
        $this->assertSame('req', $descriptors['http_requests']->unit);
    }

    // ── MetricView ───────────────────────────────────────────────────────

    #[Test]
    public function viewFiltersLabelsOnIncrement(): void
    {
        $registry = new MetricRegistry();
        $registry->addView(new MetricView('http.*', allowedLabels: ['method']));

        $registry->increment('http.requests', 1.0, ['method' => 'GET', 'path' => '/api', 'host' => 'web1']);

        $collected = $registry->collect();
        $counter = array_values($collected->counters)[0];

        $this->assertSame(['method' => 'GET'], $counter->labels);
    }

    #[Test]
    public function viewFiltersLabelsOnHistogram(): void
    {
        $registry = new MetricRegistry([0.1, 1.0]);
        $registry->addView(new MetricView('http.*', allowedLabels: ['method']));

        $registry->histogram('http.duration', 0.5, ['method' => 'POST', 'path' => '/submit']);

        $collected = $registry->collect();
        $histogram = array_values($collected->histograms)[0];

        $this->assertSame(['method' => 'POST'], $histogram->labels);
    }

    #[Test]
    public function viewDoesNotAffectUnmatchedMetrics(): void
    {
        $registry = new MetricRegistry();
        $registry->addView(new MetricView('http.*', allowedLabels: ['method']));

        $registry->increment('grpc.requests', 1.0, ['service' => 'users', 'method' => 'List']);

        $collected = $registry->collect();
        $counter = array_values($collected->counters)[0];

        // grpc.* doesn't match http.* view — labels preserved
        $this->assertSame(['method' => 'List', 'service' => 'users'], $counter->labels);
    }

    #[Test]
    public function multipleViewsApplyInOrder(): void
    {
        $registry = new MetricRegistry();
        $registry->addView(new MetricView('*', allowedLabels: ['method', 'status', 'path']));
        $registry->addView(new MetricView('http.*', allowedLabels: ['method', 'status']));

        $registry->increment('http.requests', 1.0, ['method' => 'GET', 'status' => '200', 'path' => '/api']);

        $collected = $registry->collect();
        $counter = array_values($collected->counters)[0];

        // First view keeps method+status+path, second further strips path
        $this->assertSame(['method' => 'GET', 'status' => '200'], $counter->labels);
    }

    // ── Exemplars ────────────────────────────────────────────────────────

    #[Test]
    public function incrementWithExemplarAttachesExemplar(): void
    {
        $registry = new MetricRegistry();
        $exemplar = new Exemplar('trace-1', 'span-2', 1.0, 1234567890.0);

        $registry->incrementWithExemplar('http_requests', 1.0, ['method' => 'GET'], $exemplar);

        $collected = $registry->collect();
        $counter = array_values($collected->counters)[0];

        $this->assertSame($exemplar, $counter->exemplar());
    }

    #[Test]
    public function histogramWithExemplarAttachesExemplar(): void
    {
        $registry = new MetricRegistry([0.1, 1.0]);
        $exemplar = new Exemplar('trace-x', 'span-y', 0.5, 9999999.0);

        $registry->histogramWithExemplar('http_duration', 0.5, ['method' => 'POST'], $exemplar);

        $collected = $registry->collect();
        $histogram = array_values($collected->histograms)[0];

        $bucketExemplars = $histogram->bucketExemplars();
        $this->assertNotNull($bucketExemplars['1']);
        $this->assertSame('trace-x', $bucketExemplars['1']->traceId);
    }

    // ── Combined ─────────────────────────────────────────────────────────

    #[Test]
    public function viewAndExemplarTogether(): void
    {
        $registry = new MetricRegistry();
        $registry->addView(new MetricView('http.*', allowedLabels: ['method']));

        $exemplar = new Exemplar('t1', 's1', 42.0);
        $registry->incrementWithExemplar('http.requests', 1.0, ['method' => 'GET', 'path' => '/drop'], $exemplar);

        $collected = $registry->collect();
        $counter = array_values($collected->counters)[0];

        // View stripped path
        $this->assertSame(['method' => 'GET'], $counter->labels);
        // Exemplar preserved
        $this->assertSame('t1', $counter->exemplar()?->traceId);
    }
}
