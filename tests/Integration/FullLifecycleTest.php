<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Integration;

use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the three pillars work together: a traced operation
 * that logs and records metrics produces correlated telemetry.
 */
final class FullLifecycleTest extends TestCase
{
    #[Test]
    public function threePillarsCorrelatedInSingleRequest(): void
    {
        // Setup
        $logHandler = new NullHandler(capture: true);
        $exporter = new NullExporter();
        $metrics = new MetricRegistry();
        $tracer = new TracerImpl($exporter);

        $logger = new StructuredLogger(LogLevel::Debug, $tracer);
        $logger->addHandler($logHandler);

        $obs = new ObservabilityFacade($logger, $metrics, $tracer);

        // Simulate request
        $rootSpan = $obs->startSpan('GET /orders', SpanKind::Server);
        $obs->log(LogLevel::Info, 'Processing order list');
        $obs->increment('orders.listed');

        // Nested operation
        $dbSpan = $obs->startSpan('db.query', SpanKind::Client);
        $dbSpan->setAttribute('db.statement', 'SELECT * FROM orders');
        $obs->histogram('db.query_ms', 12.5);
        $dbSpan->end();

        $rootSpan->setStatus(SpanStatus::Ok);
        $rootSpan->end();
        $obs->flush();

        // Assertions: Logging
        $entries = $logHandler->captured();
        self::assertCount(1, $entries);
        self::assertNotNull($entries[0]->traceId, 'Log should have trace correlation');
        self::assertSame($rootSpan->traceId, $entries[0]->traceId);

        // Assertions: Metrics
        $collected = $metrics->collect();
        self::assertCount(1, $collected->counters); // orders.listed
        self::assertCount(1, $collected->histograms); // db.query_ms

        // Assertions: Tracing
        self::assertSame(1, $exporter->exportCount());
    }

    #[Test]
    public function gracefulDegradationOnExporterFailure(): void
    {
        $metrics = new MetricRegistry();
        $tracer = new TracerImpl();
        $logger = new StructuredLogger(LogLevel::Debug, $tracer);

        $obs = new ObservabilityFacade($logger, $metrics, $tracer);

        // Operations must succeed even with no exporter
        $span = $obs->startSpan('safe');
        $obs->log(LogLevel::Info, 'still works');
        $obs->increment('safe_count');
        $span->end();
        $obs->flush();

        $this->addToAssertionCount(1); // Reaching this line means nothing escaped
    }

    #[Test]
    public function nestedSpansMaintainParentChild(): void
    {
        $tracer = new TracerImpl();
        $metrics = new MetricRegistry();
        $logger = new StructuredLogger(LogLevel::Debug, $tracer);
        $obs = new ObservabilityFacade($logger, $metrics, $tracer);

        $parent = $obs->startSpan('parent', SpanKind::Server);
        $child = $obs->startSpan('child', SpanKind::Client);

        self::assertSame($parent->traceId, $child->traceId);
        self::assertSame($parent->spanId, $child->parentSpanId);

        $child->end();
        $parent->end();
    }
}
