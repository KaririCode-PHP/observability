<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\TestCase;

final class TracerImplTest extends TestCase
{
    public function testStartSpanReturnsActiveSpan(): void
    {
        $tracer = new TracerImpl();
        $span = $tracer->startSpan('root');

        self::assertSame($span, $tracer->activeSpan());
    }

    public function testNestedSpansFormParentChild(): void
    {
        $tracer = new TracerImpl();
        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        self::assertSame($parent->spanId, $child->parentSpanId);
        self::assertSame($parent->traceId, $child->traceId);
    }

    public function testEndingSpanPopsStack(): void
    {
        $tracer = new TracerImpl();
        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        $child->end();
        self::assertSame($parent, $tracer->activeSpan());
    }

    public function testNoActiveSpanWhenEmpty(): void
    {
        $tracer = new TracerImpl();
        self::assertNull($tracer->activeSpan());
    }

    public function testFlushExportsFinishedSpans(): void
    {
        $exporter = new NullExporter();
        $tracer = new TracerImpl($exporter);

        $span = $tracer->startSpan('test');
        $span->end();
        $tracer->flush();

        self::assertSame(1, $exporter->exportCount());
    }

    public function testAutoFlushOnBatchThreshold(): void
    {
        $exporter = new NullExporter();
        $tracer = new TracerImpl($exporter, options: new TracerOptions(batchSize: 2));

        $tracer->startSpan('a')->end();
        self::assertSame(0, $exporter->exportCount());

        $tracer->startSpan('b')->end();
        self::assertSame(1, $exporter->exportCount());
    }

    public function testExplicitParentSpan(): void
    {
        $tracer = new TracerImpl();
        $parent = $tracer->startSpan('parent');
        $parent->end();

        $child = $tracer->startSpan('child', SpanKind::Client, $parent);
        self::assertSame($parent->traceId, $child->traceId);
        self::assertSame($parent->spanId, $child->parentSpanId);
    }
}
