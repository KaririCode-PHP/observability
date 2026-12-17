<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Configuration;

use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Core\Metrics\AggregationTemporality;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\ValueObject\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfigurationAndVOTest extends TestCase
{
    // ── SpanLimits ───────────────────────────────────────────────────────

    #[Test]
    public function spanLimitsDefaults(): void
    {
        $limits = new SpanLimits();
        $this->assertSame(128, $limits->maxAttributes);
        $this->assertSame(128, $limits->maxEvents);
        $this->assertSame(1024, $limits->maxAttributeValueLength);
        $this->assertSame(128, $limits->maxLinks);
    }

    #[Test]
    public function spanLimitsUnlimited(): void
    {
        $limits = SpanLimits::unlimited();
        $this->assertSame(PHP_INT_MAX, $limits->maxAttributes);
    }

    #[Test]
    public function spanLimitsCustom(): void
    {
        $limits = new SpanLimits(maxAttributes: 10, maxEvents: 5);
        $this->assertSame(10, $limits->maxAttributes);
        $this->assertSame(5, $limits->maxEvents);
    }

    // ── MetricView ───────────────────────────────────────────────────────

    #[Test]
    public function metricViewExactMatch(): void
    {
        $view = new MetricView('http.requests');
        $this->assertTrue($view->matches('http.requests'));
        $this->assertFalse($view->matches('http.errors'));
    }

    #[Test]
    public function metricViewWildcardMatch(): void
    {
        $view = new MetricView('http.*');
        $this->assertTrue($view->matches('http.requests'));
        $this->assertTrue($view->matches('http.duration_ms'));
        $this->assertFalse($view->matches('grpc.requests'));
    }

    #[Test]
    public function metricViewGlobalWildcard(): void
    {
        $view = new MetricView('*');
        $this->assertTrue($view->matches('anything'));
    }

    #[Test]
    public function metricViewFilterLabels(): void
    {
        $view = new MetricView('http.*', allowedLabels: ['method', 'status']);
        $labels = ['method' => 'GET', 'status' => '200', 'path' => '/api/v1'];
        $filtered = $view->filterLabels($labels);

        $this->assertSame(['method' => 'GET', 'status' => '200'], $filtered);
    }

    #[Test]
    public function metricViewNullLabelsKeepsAll(): void
    {
        $view = new MetricView('test', allowedLabels: null);
        $labels = ['a' => '1', 'b' => '2'];
        $this->assertSame($labels, $view->filterLabels($labels));
    }

    #[Test]
    public function metricViewEmptyLabelsDropsAll(): void
    {
        $view = new MetricView('test', allowedLabels: []);
        $labels = ['a' => '1', 'b' => '2'];
        $this->assertSame([], $view->filterLabels($labels));
    }

    // ── Resource ─────────────────────────────────────────────────────────

    #[Test]
    public function resourceConstruction(): void
    {
        $resource = new Resource('my-service', '1.0.0', 'staging');
        $this->assertSame('my-service', $resource->serviceName);
        $this->assertSame('1.0.0', $resource->serviceVersion);
        $this->assertSame('staging', $resource->environment);
    }

    #[Test]
    public function resourceDetect(): void
    {
        $resource = Resource::detect('api-gateway', '2.1.0', 'production');
        $this->assertSame('api-gateway', $resource->serviceName);
        $this->assertNotEmpty($resource->hostName);
        $this->assertNotEmpty($resource->osType);
    }

    #[Test]
    public function resourceToAttributes(): void
    {
        $resource = new Resource('svc', '1.0.0', 'prod', 'host1', 'Linux');
        $attrs = $resource->toAttributes();

        $this->assertSame('svc', $attrs['service.name']);
        $this->assertSame('1.0.0', $attrs['service.version']);
        $this->assertSame('prod', $attrs['deployment.environment']);
        $this->assertSame('host1', $attrs['host.name']);
        $this->assertSame('kariricode-observability', $attrs['telemetry.sdk.name']);
    }

    #[Test]
    public function resourceMergesExtraAttributes(): void
    {
        $resource = new Resource('svc', attributes: ['custom.key' => 'custom.value']);
        $attrs = $resource->toAttributes();
        $this->assertSame('custom.value', $attrs['custom.key']);
    }

    // ── MetricDescriptor ─────────────────────────────────────────────────

    #[Test]
    public function metricDescriptor(): void
    {
        $desc = new MetricDescriptor('http.duration', MetricType::Histogram, 'Request duration', 'ms');
        $this->assertSame('http.duration', $desc->name);
        $this->assertSame(MetricType::Histogram, $desc->type);
        $this->assertSame('Request duration', $desc->description);
        $this->assertSame('ms', $desc->unit);
    }

    // ── Exemplar ─────────────────────────────────────────────────────────

    #[Test]
    public function exemplarConstruction(): void
    {
        $exemplar = new Exemplar('trace-1', 'span-2', 42.5, 1234567.89);
        $this->assertSame('trace-1', $exemplar->traceId);
        $this->assertSame('span-2', $exemplar->spanId);
        $this->assertSame(42.5, $exemplar->value);
    }

    #[Test]
    public function exemplarFromContextWithValidIds(): void
    {
        $exemplar = Exemplar::fromContext('trace-x', 'span-y', 10.0);
        $this->assertNotNull($exemplar);
        $this->assertSame('trace-x', $exemplar->traceId);
        $this->assertGreaterThan(0, $exemplar->timestamp);
    }

    #[Test]
    public function exemplarFromContextReturnsNullWithoutIds(): void
    {
        $this->assertNull(Exemplar::fromContext(null, 'span', 1.0));
        $this->assertNull(Exemplar::fromContext('trace', null, 1.0));
    }

    // ── AggregationTemporality ───────────────────────────────────────────

    #[Test]
    public function aggregationTemporalityCases(): void
    {
        $this->assertSame('Cumulative', AggregationTemporality::Cumulative->name);
        $this->assertSame('Delta', AggregationTemporality::Delta->name);
        $this->assertCount(2, AggregationTemporality::cases());
    }
}
