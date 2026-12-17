<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute;

use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Attribute\InstrumentedCallable;
use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What an instrumented call records, attribute by attribute: span attributes,
 * argument and result descriptions, log levels and contexts, metric switches.
 */
final class InstrumentedCallableRecordingTest extends TestCase
{
    private SpyExporter $exporter;

    private TracerImpl $tracer;

    private NullHandler $logs;

    private StructuredLogger $logger;

    protected function setUp(): void
    {
        $this->exporter = new SpyExporter();
        $this->tracer = new TracerImpl($this->exporter, new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()));
        $this->logs = new NullHandler(capture: true);
        $this->logger = new StructuredLogger(LogLevel::Debug);
        $this->logger->addHandler($this->logs);
    }

    #[Test]
    public function argumentsAndResultAreDescribedNeverDumped(): void
    {
        $stream = fopen('php://memory', 'r');
        $callable = $this->instrumented(static fn(mixed ...$args): string => 'done', new Traced(
            spanName: 'calc',
            kind: SpanKind::Client,
            attributes: ['component' => 'billing'],
            recordArgs: true,
            recordResult: true,
        ));

        $callable('abc', true, false, 42, 1.5, null, new \stdClass(), [1, 2], str_repeat('x', 300), $stream);

        $span = $this->onlySpan();
        self::assertSame(SpanKind::Client, $span->kind);
        self::assertSame([
            'component' => 'billing',
            'arg.0' => 'abc', 'arg.1' => 'true', 'arg.2' => 'false', 'arg.3' => '42', 'arg.4' => '1.5',
            'arg.5' => 'null', 'arg.6' => 'stdClass', 'arg.7' => 'array(2)', 'arg.8' => str_repeat('x', 256),
            'arg.9' => 'resource (stream)', 'result' => 'done',
        ], $span->attributes);
    }

    #[Test]
    public function aFailureMarksTheSpanAndKeepsTheExceptionEventUnlessDisabled(): void
    {
        $recorded = $this->instrumented(static fn(): never => throw new \DomainException('boom'), new Traced(spanName: 'a'));
        $silent = $this->instrumented(static fn(): never => throw new \DomainException('boom'), new Traced(spanName: 'b', recordException: false));

        foreach ([$recorded, $silent] as $callable) {
            try {
                $callable();
                self::fail('The exception must propagate');
            } catch (\DomainException) {
            }
        }

        [$first, $second] = [$this->exporter->batches[0][0] ?? null, $this->exporter->batches[1][0] ?? null];
        self::assertInstanceOf(SpanImpl::class, $first);
        self::assertInstanceOf(SpanImpl::class, $second);
        self::assertSame([SpanStatus::Error, 'boom', 1], [$first->status, $first->statusDescription, count($first->events)]);
        self::assertSame([SpanStatus::Error, 0], [$second->status, count($second->events)]);
    }

    #[Test]
    public function logLevelsAndContextsFollowTheLoggedAttribute(): void
    {
        $logged = new Logged(entryLevel: LogLevel::Info, exitLevel: LogLevel::Notice, errorLevel: LogLevel::Critical, logArgs: true, logResult: true);
        $double = new InstrumentedCallable(static fn(int $x): int => $x * 2, self::metadata(logged: $logged), new Telemetry(logger: $this->logger));
        $fail = new InstrumentedCallable(static fn(): never => throw new \LogicException('nope'), self::metadata(logged: $logged), new Telemetry(logger: $this->logger));

        $double(7);
        try {
            $fail();
        } catch (\LogicException) {
        }

        self::assertSame([
            [LogLevel::Info, 'Entering op', ['method' => 'op', 'args' => ['7']]],
            [LogLevel::Notice, 'Exiting op', ['method' => 'op', 'result' => '14']],
            [LogLevel::Info, 'Entering op', ['method' => 'op', 'args' => []]],
            [LogLevel::Critical, 'Exception in op: nope', ['method' => 'op', 'exception' => \LogicException::class, 'message' => 'nope']],
        ], array_map(static fn(LogEntry $entry): array => [$entry->level, $entry->message, $entry->context], $this->logs->captured()));
    }

    #[Test]
    public function metricSwitchesAndLabelsAreHonoured(): void
    {
        $registry = new MetricRegistry();
        $callable = new InstrumentedCallable(
            static fn(): never => throw new \RuntimeException('x'),
            self::metadata(metered: new Metered(metricName: 'calc', recordDuration: false, recordErrors: false, labels: ['tier' => 'gold'])),
            new Telemetry(metrics: $registry),
        );

        try {
            $callable();
        } catch (\RuntimeException) {
        }

        $snapshot = $registry->collect();
        self::assertSame([['calc_total', ['tier' => 'gold'], 1.0]], array_values(array_map(
            static fn($counter): array => [$counter->name, $counter->labels, $counter->value()],
            $snapshot->counters,
        )));
        self::assertSame([], $snapshot->histograms);
    }

    #[Test]
    public function brokenTelemetryNeverBreaksTheCall(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->method('log')->willThrowException(new \RuntimeException('sink down'));
        $callable = new InstrumentedCallable(static fn(): string => 'ok', self::metadata(logged: new Logged()), new Telemetry(logger: $logger));

        self::assertSame('ok', $callable());
    }

    private function instrumented(\Closure $callable, Traced $traced): InstrumentedCallable
    {
        return new InstrumentedCallable($callable, self::metadata(traced: $traced), new Telemetry(tracer: $this->tracer));
    }

    private function onlySpan(): SpanImpl
    {
        $span = $this->exporter->batches[0][0] ?? null;

        return $span instanceof SpanImpl ? $span : self::fail('One exported span expected');
    }

    private static function metadata(?Traced $traced = null, ?Metered $metered = null, ?Logged $logged = null): MethodMetadata
    {
        return new MethodMetadata('App\\Calc', 'run', $traced, $metered, $logged, 'op');
    }
}
