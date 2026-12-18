<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TracerTest extends TestCase
{
    #[Test]
    public function startSpanReturnsActiveSpan(): void
    {
        $tracer = new Tracer();
        $span = $tracer->startSpan('root');

        self::assertSame($span, $tracer->activeSpan());
    }

    #[Test]
    public function nestedSpansFormParentChild(): void
    {
        $tracer = new Tracer();
        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        self::assertSame($parent->spanId, $child->parentSpanId);
        self::assertSame($parent->traceId, $child->traceId);
    }

    #[Test]
    public function endingSpanPopsStack(): void
    {
        $tracer = new Tracer();
        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        $child->end();
        self::assertSame($parent, $tracer->activeSpan());
    }

    #[Test]
    public function noActiveSpanWhenEmpty(): void
    {
        $tracer = new Tracer();
        self::assertNull($tracer->activeSpan());
    }

    #[Test]
    public function flushExportsFinishedSpans(): void
    {
        $exporter = new NullExporter();
        $tracer = new Tracer($exporter);

        $span = $tracer->startSpan('test');
        $span->end();
        $tracer->flush();

        self::assertSame(1, $exporter->exportCount());
    }

    #[Test]
    public function autoFlushOnBatchThreshold(): void
    {
        $exporter = new NullExporter();
        $tracer = new Tracer($exporter, options: new TracerOptions(batchSize: 2));

        $tracer->startSpan('a')->end();
        self::assertSame(0, $exporter->exportCount());

        $tracer->startSpan('b')->end();
        self::assertSame(1, $exporter->exportCount());
    }

    #[Test]
    public function explicitParentSpan(): void
    {
        $tracer = new Tracer();
        $parent = $tracer->startSpan('parent');
        $parent->end();

        $child = $tracer->startSpan('child', SpanKind::Client, $parent);
        self::assertSame($parent->traceId, $child->traceId);
        self::assertSame($parent->spanId, $child->parentSpanId);
    }
}
