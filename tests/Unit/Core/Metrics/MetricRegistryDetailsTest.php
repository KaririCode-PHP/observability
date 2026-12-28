<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Metrics;

use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Exception\InvalidMetricNameException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Registry details that only series identity and snapshots reveal: name
 * validation on every recording path, canonical series keys, cloned
 * instruments and inclusive bucket boundaries.
 */
final class MetricRegistryDetailsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(MetricRegistry, Exemplar): void}> */
    public static function recordingMethods(): iterable
    {
        yield 'increment' => [static fn(MetricRegistry $r, Exemplar $e) => $r->increment('bad name')];
        yield 'incrementWithExemplar' => [static fn(MetricRegistry $r, Exemplar $e) => $r->incrementWithExemplar('bad name', 1.0, [], $e)];
        yield 'gauge' => [static fn(MetricRegistry $r, Exemplar $e) => $r->gauge('bad name', 1.0)];
        yield 'histogram' => [static fn(MetricRegistry $r, Exemplar $e) => $r->histogram('bad name', 1.0)];
        yield 'histogramWithExemplar' => [static fn(MetricRegistry $r, Exemplar $e) => $r->histogramWithExemplar('bad name', 1.0, [], $e)];
    }

    /** @param \Closure(MetricRegistry, Exemplar): void $record */
    #[DataProvider('recordingMethods')]
    #[Test]
    public function everyRecordingPathRejectsAnInvalidName(\Closure $record): void
    {
        $this->expectException(InvalidMetricNameException::class);
        $this->expectExceptionCode(8220);

        $record(new MetricRegistry(), new Exemplar('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 1.0));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameWithALineBreakIsRejected(): void
    {
        $this->expectException(InvalidMetricNameException::class);

        new MetricRegistry()->increment("jobs_total\n");
    }

    #[Test]
    public function seriesKeysAreCanonicalWhateverTheLabelOrder(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('jobs');
        $registry->increment('http_requests', 1.0, ['status' => '200', 'method' => 'GET']);
        $registry->increment('http_requests', 1.0, ['method' => 'GET', 'status' => '200']);

        $counters = $registry->collect()->counters;

        self::assertSame(['http_requests{method=GET,status=200}', 'jobs'], self::sortedKeys($counters));
        self::assertSame(2.0, $counters['http_requests{method=GET,status=200}']->value());
    }

    #[Test]
    public function snapshotsHoldCopiesOfGaugesAndHistograms(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('depth', 1.0);
        $registry->histogram('latency', 0.2);

        $snapshot = $registry->collect();
        $registry->gauge('depth', 5.0);
        $registry->histogram('latency', 0.3);

        self::assertSame(1.0, $snapshot->gauges['depth']->value());
        self::assertSame(1, $snapshot->histograms['latency']->count());
        self::assertSame(2, $registry->collect()->histograms['latency']->count());
    }

    #[Test]
    public function aValueOnABoundaryCountsInThatBucket(): void
    {
        $registry = new MetricRegistry([0.5, 1.0]);
        $registry->histogram('latency', 0.5);

        $buckets = $registry->collect()->histograms['latency']->buckets();

        self::assertSame(1, $buckets[array_key_first($buckets)], 'le="0.5" includes 0.5');
    }

    #[Test]
    public function anExemplarWithoutTimestampCarriesZero(): void
    {
        self::assertSame(0.0, new Exemplar('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 1.0)->timestamp);
    }

    /**
     * @param array<string, mixed> $series
     * @return list<string>
     */
    private static function sortedKeys(array $series): array
    {
        $keys = array_keys($series);
        sort($keys);

        return $keys;
    }
}
