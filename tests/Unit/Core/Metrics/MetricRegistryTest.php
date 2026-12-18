<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Metrics;

use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Exception\InvalidMetricNameException;
use KaririCode\Observability\Exception\NegativeIncrementException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MetricRegistryTest extends TestCase
{
    #[Test]
    public function incrementCreatesCounter(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('http_requests');

        $collected = $registry->collect();
        self::assertNotSame([], $collected->counters);
        self::assertCount(1, $collected->counters);
    }

    #[Test]
    public function incrementAccumulates(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', 3.0);
        $registry->increment('requests', 2.0);

        $counter = array_values($registry->collect()->counters)[0];
        self::assertSame(5.0, $counter->value());
    }

    #[Test]
    public function negativeIncrementThrows(): void
    {
        $this->expectException(NegativeIncrementException::class);
        $this->expectExceptionCode(8221);

        $registry = new MetricRegistry();
        $registry->increment('bad', -1.0);
    }

    #[Test]
    public function gaugeRecordsLatestValue(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('memory', 100.0);
        $registry->gauge('memory', 200.0);

        $gauge = array_values($registry->collect()->gauges)[0];
        self::assertSame(200.0, $gauge->value());
    }

    #[Test]
    public function histogramTracksDistribution(): void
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

    #[Test]
    public function labelsCreateSeparateSeries(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', labels: ['method' => 'GET']);
        $registry->increment('requests', labels: ['method' => 'POST']);

        self::assertCount(2, $registry->collect()->counters);
    }

    #[Test]
    public function invalidMetricNameThrows(): void
    {
        $this->expectException(InvalidMetricNameException::class);
        $this->expectExceptionCode(8220);

        $registry = new MetricRegistry();
        $registry->increment('123-invalid!');
    }

    #[Test]
    public function resetClearsAll(): void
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

    #[Test]
    public function collectReturnsASnapshotThatLaterWritesDoNotChange(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('jobs_total');

        $snapshot = $registry->collect();
        $registry->increment('jobs_total', 4.0);

        self::assertSame(1.0, array_values($snapshot->counters)[0]->value());
        self::assertSame(5.0, array_values($registry->collect()->counters)[0]->value());
    }
}
