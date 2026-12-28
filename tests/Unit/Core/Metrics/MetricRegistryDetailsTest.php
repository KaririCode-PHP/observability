<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Metrics;

use KaririCode\Observability\Core\Exporter\PrometheusExporter;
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

    /** @return iterable<string, array{array<string, string>, array<string, string>}> */
    public static function ambiguousLabelSets(): iterable
    {
        yield 'comma and equals in value' => [['a' => 'b,c=d'], ['a' => 'b', 'c' => 'd']];
        yield 'equals in key or value' => [['a=b' => 'c'], ['a' => 'b=c']];
        yield 'comma in value or key' => [['a' => 'b,c', 'd' => 'e'], ['a' => 'b', 'c,d' => 'e']];
        yield 'literal escape text in value' => [['a' => 'b%2Cc'], ['a' => 'b,c']];
        yield 'literal escape text in key' => [['a%3Db' => 'c'], ['a=b' => 'c']];
        yield 'escaped values cannot alias literal escapes' => [['a' => 'b,c%3Dd'], ['a' => 'b,c=d']];
        yield 'escaped keys cannot alias literal escapes' => [['a,b%3Dc' => 'd'], ['a,b=c' => 'd']];
        yield 'equals after empty value' => [['a' => '='], ['a=' => '']];
    }

    /**
     * @param array<string, string> $left
     * @param array<string, string> $right
     */
    #[DataProvider('ambiguousLabelSets')]
    #[Test]
    public function delimiterLikeLabelDataPreservesDistinctSeries(array $left, array $right): void
    {
        $registry = new MetricRegistry();
        $exemplar = new Exemplar('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 1.0);

        $registry->increment('requests', 2.0, $left);
        $registry->incrementWithExemplar('requests', 3.0, $right, $exemplar);
        $registry->increment('requests', 4.0, array_reverse($left, preserve_keys: true));
        $registry->gauge('depth', 7.0, $left);
        $registry->gauge('depth', 11.0, $right);
        $registry->histogram('duration', 1.0, $left);
        $registry->histogramWithExemplar('duration', 2.0, $right, $exemplar);
        $registry->summary('duration', 3.0, array_reverse($left, preserve_keys: true));

        $snapshot = $registry->collect();
        $counters = array_values($snapshot->counters);
        $gauges = array_values($snapshot->gauges);
        $histograms = array_values($snapshot->histograms);
        ksort($left);
        ksort($right);

        self::assertCount(2, $counters);
        self::assertSame($left, $counters[0]->labels);
        self::assertSame(6.0, $counters[0]->value());
        self::assertSame($right, $counters[1]->labels);
        self::assertSame(3.0, $counters[1]->value());
        self::assertSame($exemplar, $counters[1]->exemplar());
        self::assertCount(2, $gauges);
        self::assertSame($left, $gauges[0]->labels);
        self::assertSame(7.0, $gauges[0]->value());
        self::assertSame($right, $gauges[1]->labels);
        self::assertSame(11.0, $gauges[1]->value());
        self::assertCount(2, $histograms);
        self::assertSame($left, $histograms[0]->labels);
        self::assertSame(2, $histograms[0]->count());
        self::assertSame($right, $histograms[1]->labels);
        self::assertSame(1, $histograms[1]->count());
    }

    #[Test]
    public function escapedKeysRetainMetricIdentityAndCanonicalDelimiters(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', 2.0, ['a' => 'b,c=d']);
        $registry->increment('other', 7.0, ['a' => 'b,c=d']);
        $registry->increment('requests', 3.0, ['a' => 'b', 'c' => 'd']);

        $counters = $registry->collect()->counters;
        self::assertSame([
            'other[a=b%2Cc%3Dd]',
            'requests[a=b%2Cc%3Dd]',
            'requests{a=b,c=d}',
        ], self::sortedKeys($counters));
        self::assertSame(2.0, $counters['requests[a=b%2Cc%3Dd]']->value());
        self::assertSame(7.0, $counters['other[a=b%2Cc%3Dd]']->value());
        self::assertSame(3.0, $counters['requests{a=b,c=d}']->value());
    }

    #[Test]
    public function valueThatIsNotAStringIsRecordedBesideOneThatHoldsASeparator(): void
    {
        /** @var array<string, string> $labels An application without static analysis passes the status as an integer. */
        $labels = ['status' => 200, 'route' => '/a,b'];

        $registry = new MetricRegistry();
        $registry->increment('requests', labels: $labels);

        self::assertSame(['requests[route=/a%2Cb,status=200]'], self::sortedKeys($registry->collect()->counters));
    }

    #[Test]
    public function unambiguousPercentageTextRetainsItsExistingSeriesKey(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', labels: ['a%3Db' => 'c%2Cd']);

        self::assertSame(['requests{a%3Db=c%2Cd}'], self::sortedKeys($registry->collect()->counters));
    }

    #[Test]
    public function expositionPreservesTheOriginalLabelValues(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('requests', 2.0, ['a' => 'b,c=d']);
        $registry->increment('requests', 3.0, ['c' => 'd', 'a' => 'b']);

        $output = new PrometheusExporter($registry)->render();

        self::assertStringContainsString('requests{a="b,c=d"} 2', $output);
        self::assertStringContainsString('requests{a="b",c="d"} 3', $output);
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
    public function mutatingSnapshotGaugeDoesNotChangeTheRegistry(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('depth', 1.0);

        $snapshot = $registry->collect();
        $snapshot->gauges['depth']->set(99.0);

        self::assertSame(99.0, $snapshot->gauges['depth']->value());
        self::assertSame(1.0, $registry->collect()->gauges['depth']->value());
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
