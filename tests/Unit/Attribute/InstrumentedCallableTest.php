<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute;

use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Attribute\InstrumentedCallable;
use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * InstrumentedCallable reads what to record from MethodMetadata and where
 * from Telemetry (ADR-016).
 */
final class InstrumentedCallableTest extends TestCase
{
    #[Test]
    public function returnValueIsPreserved(): void
    {
        self::assertSame(10, (new InstrumentedCallable(static fn(int $x): int => $x * 2, self::metadata()))(5));
    }

    #[Test]
    public function successEndsTheSpanAndLeavesItsStatusUnset(): void
    {
        $span = $this->createMock(Span::class);
        $span->expects(self::never())->method('setStatus');
        $span->expects(self::once())->method('end');
        $tracer = $this->createMock(Tracer::class);
        $tracer->expects(self::once())->method('startSpan')->with('test.op', SpanKind::Internal)->willReturn($span);

        $callable = new InstrumentedCallable(static fn(): string => 'result', self::metadata(traced: new Traced(spanName: 'test.op')), new Telemetry(tracer: $tracer));

        self::assertSame('result', $callable());
    }

    #[Test]
    public function failureSetsErrorStatusAndRecordsTheException(): void
    {
        $span = $this->createMock(Span::class);
        $span->expects(self::once())->method('setStatus')->with(SpanStatus::Error, 'fail');
        $span->expects(self::once())->method('recordException');
        $span->expects(self::once())->method('end');
        $tracer = $this->createMock(Tracer::class);
        $tracer->method('startSpan')->willReturn($span);

        $callable = new InstrumentedCallable(
            static fn(): never => throw new \RuntimeException('fail'),
            self::metadata(traced: new Traced(spanName: 'test.fail')),
            new Telemetry(tracer: $tracer),
        );

        $this->expectException(\RuntimeException::class);
        $callable();
    }

    #[Test]
    public function durationIsMeasuredWithTheTelemetryClock(): void
    {
        $registry = new MetricRegistry();
        $clock = new FrozenClock(startNanos: 0);
        $callable = new InstrumentedCallable(
            static function () use ($clock): string {
                $clock->advanceNanos(12_500_000);

                return 'ok';
            },
            self::metadata(metered: new Metered(metricName: 'ops')),
            new Telemetry(metrics: $registry, clock: $clock),
        );

        $callable();

        $snapshot = $registry->collect();
        self::assertSame(['ops_total'], $this->names($snapshot->counters));
        $histogram = array_values($snapshot->histograms)[0] ?? self::fail('One histogram expected');
        self::assertSame(12.5, $histogram->sum());
    }

    #[Test]
    public function failureIncrementsTheErrorCounter(): void
    {
        $registry = new MetricRegistry();
        $callable = new InstrumentedCallable(
            static fn(): never => throw new \RuntimeException('boom'),
            self::metadata(metered: new Metered(metricName: 'ops')),
            new Telemetry(metrics: $registry),
        );

        try {
            $callable();
        } catch (\RuntimeException) {
        }

        $names = $this->names($registry->collect()->counters);
        sort($names);
        self::assertSame(['ops_errors_total', 'ops_total'], $names);
    }

    #[Test]
    public function aPillarWithoutItsAttributeIsSkipped(): void
    {
        $registry = new MetricRegistry();

        (new InstrumentedCallable(static fn(): string => 'ok', self::metadata(traced: new Traced()), new Telemetry(metrics: $registry)))();

        self::assertSame([], $registry->collect()->counters, 'No #[Metered], so no metrics even with a registry');
    }

    #[Test]
    public function loggerReceivesEntryAndExit(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug);
        $logger->addHandler($handler);

        (new InstrumentedCallable(static fn(): string => 'done', self::metadata(logged: new Logged()), new Telemetry(logger: $logger)))();

        $messages = array_map(static fn(LogEntry $entry): string => $entry->message, $handler->captured());
        self::assertSame(['Entering my.method', 'Exiting my.method'], $messages);
    }

    private static function metadata(?Traced $traced = null, ?Metered $metered = null, ?Logged $logged = null): MethodMetadata
    {
        return new MethodMetadata(
            className: 'App\\Service',
            methodName: 'method',
            traced: $traced,
            metered: $metered,
            logged: $logged,
            defaultSpanName: 'my.method',
        );
    }

    /**
     * @param array<string, Counter> $counters
     * @return list<string>
     */
    private function names(array $counters): array
    {
        return array_values(array_map(static fn(Counter $counter): string => $counter->name, $counters));
    }
}
