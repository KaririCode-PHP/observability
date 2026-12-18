<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\Metric\Gauge;
use KaririCode\Observability\Core\Metrics\Metric\Histogram;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Metrics\MetricSnapshot;
use KaririCode\Observability\Integration\ObservableGauges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservableGauges::class)]
final class ObservableGaugesTest extends TestCase
{
    #[Test]
    public function eachCollectionReadsTheCallbacksAgain(): void
    {
        $depth = 3;
        $metrics = new ObservableGauges(new MetricRegistry(), ['queue_depth' => static function () use (&$depth): int {
            return $depth;
        }], ['queue' => 'mail']);

        self::assertSame([['queue_depth', ['queue' => 'mail'], 3.0]], self::gauges($metrics->collect()));

        $depth = 7;

        self::assertSame([['queue_depth', ['queue' => 'mail'], 7.0]], self::gauges($metrics->collect()));
    }

    #[Test]
    public function aCallbackThatThrowsIsSkippedAndTheOthersStillRecord(): void
    {
        $metrics = new ObservableGauges(new MetricRegistry(), [
            'broken' => static fn(): int => throw new \RuntimeException('store down'),
            'log_entries_total' => static fn(): float => 12.5,
        ]);

        self::assertSame([['log_entries_total', [], 12.5]], self::gauges($metrics->collect()));
        self::assertSame(1, $metrics->skippedReads);

        $metrics->collect();

        self::assertSame(2, $metrics->skippedReads);
    }

    #[Test]
    public function theOtherCallsReachTheWrappedCollector(): void
    {
        $registry = new MetricRegistry();
        $metrics = new ObservableGauges($registry, []);

        $metrics->increment(name: 'orders_total', value: 2.0, labels: ['shop' => 'a']);
        $metrics->increment('orders_total', labels: ['shop' => 'a']);
        $metrics->gauge(name: 'temperature', value: 21.5);
        $metrics->histogram(name: 'latency_ms', value: 12.0);
        $metrics->summary(name: 'size_bytes', value: 300.0);
        $snapshot = $registry->collect();

        self::assertSame([['orders_total', ['shop' => 'a'], 3.0]], array_values(array_map(static fn(Counter $counter): array => [$counter->name, $counter->labels, $counter->value()], $snapshot->counters)));
        self::assertSame([['temperature', [], 21.5]], self::gauges($snapshot));
        self::assertSame(['latency_ms' => 1, 'size_bytes' => 1], array_column(array_map(static fn(Histogram $histogram): array => [$histogram->name, $histogram->count()], array_values($snapshot->histograms)), 1, 0));

        $metrics->reset();

        self::assertSame([], $registry->collect()->counters);
    }

    /** @return list<array{string, array<string, string>, float}> */
    private static function gauges(MetricSnapshot $snapshot): array
    {
        return array_values(array_map(static fn(Gauge $gauge): array => [$gauge->name, $gauge->labels, $gauge->value()], $snapshot->gauges));
    }
}
