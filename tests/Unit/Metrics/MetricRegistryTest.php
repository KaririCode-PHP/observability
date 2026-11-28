<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Metrics;

use KaririCode\Observability\Exception\InvalidMetricException;
use KaririCode\Observability\Exception\ObservabilityException;
use KaririCode\Observability\Metrics\MetricRegistry;
use PHPUnit\Framework\TestCase;

final class MetricRegistryTest extends TestCase
{
    public function testIncrementCreatesCounter(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('http_requests');

        $collected = $registry->collect();
        self::assertNotSame([], $collected->counters);
        self::assertCount(1, $collected->counters);
    }

    public function testIncrementAccumulates(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', 3.0);
        $registry->increment('requests', 2.0);

        $counter = array_values($registry->collect()->counters)[0];
        self::assertSame(5.0, $counter->value());
    }

    public function testNegativeIncrementThrows(): void
    {
        $this->expectException(ObservabilityException::class);
        $this->expectExceptionCode(8221);

        $registry = new MetricRegistry();
        $registry->increment('bad', -1.0);
    }

    public function testGaugeRecordsLatestValue(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('memory', 100.0);
        $registry->gauge('memory', 200.0);

        $gauge = array_values($registry->collect()->gauges)[0];
        self::assertSame(200.0, $gauge->value());
    }

    public function testHistogramTracksDistribution(): void
    {
        $registry = new MetricRegistry([0.1, 0.5, 1.0]);
        $registry->histogram('latency', 0.05);
        $registry->histogram('latency', 0.3);
        $registry->histogram('latency', 0.8);
        $registry->histogram('latency', 1.5);

        $histogram = array_values($registry->collect()->histograms)[0];
        self::assertSame(4, $histogram->count());
        self::assertEqualsWithDelta(2.65, $histogram->sum(), 0.001);
    }

    public function testLabelsCreateSeparateSeries(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', labels: ['method' => 'GET']);
        $registry->increment('requests', labels: ['method' => 'POST']);

        self::assertCount(2, $registry->collect()->counters);
    }

    public function testInvalidMetricNameThrows(): void
    {
        $this->expectException(InvalidMetricException::class);
        $this->expectExceptionCode(8220);

        $registry = new MetricRegistry();
        $registry->increment('123-invalid!');
    }

    public function testResetClearsAll(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('a');
        $registry->gauge('b', 1.0);
        $registry->histogram('c', 0.5);
        $registry->reset();

        $collected = $registry->collect();
        self::assertEmpty($collected->counters);
        self::assertEmpty($collected->gauges);
        self::assertEmpty($collected->histograms);
    }

    public function testCollectReturnsASnapshotThatLaterWritesDoNotChange(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('jobs_total');

        $snapshot = $registry->collect();
        $registry->increment('jobs_total', 4.0);

        self::assertSame(1.0, array_values($snapshot->counters)[0]->value());
        self::assertSame(5.0, array_values($registry->collect()->counters)[0]->value());
    }
}
