<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
use KaririCode\Observability\Core\Tracing\NoopSpan;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TracerExportPipelineTest extends TestCase
{
    #[Test]
    public function sequentialRootSpansStartIndependentTraces(): void
    {
        $tracer = new TracerImpl();

        $first = $tracer->startSpan('first');
        $first->end();
        $second = $tracer->startSpan('second');
        $second->end();

        self::assertNotSame($first->traceId, $second->traceId);
    }

    #[Test]
    public function childSpanJoinsItsParentTrace(): void
    {
        $tracer = new TracerImpl();

        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        self::assertSame($parent->traceId, $child->traceId);
        self::assertSame($parent->spanId, $child->parentSpanId);
    }

    #[Test]
    public function flushExportsFinishedSpansAndFlushesTheExporter(): void
    {
        $spy = new SpyExporter();
        $tracer = new TracerImpl(exporter: $spy, options: new TracerOptions(batchSize: 100));

        $tracer->startSpan('work')->end();
        self::assertSame(0, $spy->exportCalls);

        $tracer->flush();

        self::assertSame(1, $spy->exportedCount);
        self::assertSame(1, $spy->flushCalls);
    }

    #[Test]
    public function reachingTheBatchSizeExportsWithoutAnExplicitFlush(): void
    {
        $spy = new SpyExporter();
        $tracer = new TracerImpl(exporter: $spy, options: new TracerOptions(batchSize: 2));

        $tracer->startSpan('a')->end();
        $tracer->startSpan('b')->end();

        self::assertSame(2, $spy->exportedCount);
    }

    #[Test]
    public function exporterFailuresNeverReachTheCaller(): void
    {
        $this->expectNotToPerformAssertions();

        $tracer = new TracerImpl(exporter: new SpyExporter(throws: true), options: new TracerOptions(batchSize: 1));

        $tracer->startSpan('work')->end();
        $tracer->flush();
        $tracer->shutdown();
    }

    #[Test]
    public function unsampledSpansAreNeverExported(): void
    {
        $spy = new SpyExporter();
        $tracer = new TracerImpl(exporter: $spy, options: new TracerOptions(sampler: new AlwaysOffSampler()));

        $span = $tracer->startSpan('dropped');
        self::assertInstanceOf(NoopSpan::class, $span);
        $span->end();
        $tracer->flush();

        self::assertSame(0, $spy->exportedCount);
    }

    #[Test]
    public function shutdownDrainsAndClosesTheExporter(): void
    {
        $spy = new SpyExporter();
        $tracer = new TracerImpl(exporter: $spy, options: new TracerOptions(batchSize: 100));

        $tracer->startSpan('tail')->end();
        $tracer->shutdown();

        self::assertSame(1, $spy->exportedCount);
        self::assertSame(1, $spy->shutdownCalls);
    }
}
