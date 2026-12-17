<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core;

use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ObservabilityFacadeTest extends TestCase
{
    private ObservabilityFacade $obs;
    private NullHandler $logHandler;
    private MetricRegistry $metrics;
    private TracerImpl $tracer;

    protected function setUp(): void
    {
        $this->logHandler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug);
        $logger->addHandler($this->logHandler);

        $this->metrics = new MetricRegistry();
        $this->tracer = new TracerImpl(new NullExporter());

        $this->obs = new ObservabilityFacade($logger, $this->metrics, $this->tracer);
    }

    #[Test]
    public function logDelegatesToLogger(): void
    {
        $this->obs->log(LogLevel::Info, 'test', ['key' => 'val']);

        self::assertCount(1, $this->logHandler->captured());
        self::assertSame('test', $this->logHandler->captured()[0]->message);
    }

    #[Test]
    public function incrementDelegatesToMetrics(): void
    {
        $this->obs->increment('requests', 5.0);

        $collected = $this->metrics->collect();
        self::assertCount(1, $collected->counters);
    }

    #[Test]
    public function gaugeDelegatesToMetrics(): void
    {
        $this->obs->gauge('memory', 256.0);

        $collected = $this->metrics->collect();
        self::assertCount(1, $collected->gauges);
    }

    #[Test]
    public function histogramDelegatesToMetrics(): void
    {
        $this->obs->histogram('latency', 12.5);

        $collected = $this->metrics->collect();
        self::assertCount(1, $collected->histograms);
    }

    #[Test]
    public function startSpanDelegatesToTracer(): void
    {
        $span = $this->obs->startSpan('test.operation', SpanKind::Server);

        self::assertTrue($span->isRecording());
        self::assertSame('test.operation', $span->name);
        self::assertSame(SpanKind::Server, $span->kind);
    }

    #[Test]
    public function activeSpanReturnsCurrentSpan(): void
    {
        self::assertNull($this->obs->activeSpan());

        $span = $this->obs->startSpan('active');
        self::assertSame($span, $this->obs->activeSpan());
    }

    #[Test]
    public function loggerExceptionDoesNotPropagate(): void
    {
        $failLogger = new StructuredLogger();
        $failLogger->addHandler(function () {
            throw new \RuntimeException('boom');
        });

        $obs = new ObservabilityFacade($failLogger, $this->metrics, $this->tracer);
        $obs->log(LogLevel::Info, 'safe'); // Must not throw
        $this->addToAssertionCount(1); // Reaching this line means nothing escaped
    }

    #[Test]
    public function flushDoesNotThrow(): void
    {
        $this->obs->startSpan('a')->end();
        $this->obs->flush();
        $this->addToAssertionCount(1); // Reaching this line means nothing escaped
    }
}
