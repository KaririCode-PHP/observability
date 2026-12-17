<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Tracing\NoopSpan;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\TestCase;

final class TracerImplV4Test extends TestCase
{
    public function testAlwaysOffSamplerReturnsNoopSpan(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOffSampler()));
        $span = $tracer->startSpan('dropped-op', SpanKind::Server);

        $this->assertInstanceOf(NoopSpan::class, $span);
        $this->assertFalse($span->isRecording());
        $this->assertSame($span, $tracer->activeSpan());
    }

    public function testNoopSpanIsRemovedFromStackOnEnd(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOffSampler()));
        $span = $tracer->startSpan('noop');
        $span->end();

        $this->assertNull($tracer->activeSpan());
    }

    public function testNoopSpanNotExported(): void
    {
        $exporter = new NullExporter();
        $tracer = new TracerImpl($exporter, options: new TracerOptions(sampler: new AlwaysOffSampler()));

        $span = $tracer->startSpan('noop');
        $span->end();
        $tracer->flush();

        $this->assertSame(0, $exporter->exportCount());
    }

    public function testAlwaysOnSamplerReturnsRecordingSpan(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()));
        $span = $tracer->startSpan('recorded', SpanKind::Client);

        $this->assertInstanceOf(SpanImpl::class, $span);
        $this->assertTrue($span->isRecording());
    }

    public function testNestedNoopSpansCleanUpCorrectly(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOffSampler()));

        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        $this->assertSame($child, $tracer->activeSpan());
        $child->end();
        $this->assertSame($parent, $tracer->activeSpan());
        $parent->end();
        $this->assertNull($tracer->activeSpan());
    }

    public function testContextStorageRemoteParent(): void
    {
        $storage = new FiberContextStorage();
        $remoteTraceId = str_repeat('4b', 16);
        $remoteSpanId = str_repeat('00f0', 4);
        $storage->store(SpanContext::class, new SpanContext($remoteTraceId, $remoteSpanId));

        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $storage);

        $span = $tracer->startSpan('local-root', SpanKind::Server);

        // Local span should be parented to the remote span
        $this->assertSame($remoteTraceId, $span->traceId);
        $this->assertSame($remoteSpanId, $span->parentSpanId);

        $span->end();
        $storage->clear();
    }

    public function testContextStorageNotUsedWhenStackHasParent(): void
    {
        $storage = new FiberContextStorage();
        $storage->store(SpanContext::class, new SpanContext(str_repeat('a', 32), str_repeat('b', 16)));

        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $storage);

        $parent = $tracer->startSpan('parent');
        $child = $tracer->startSpan('child');

        // Child should parent to stack, not stale context storage
        $this->assertSame($parent->spanId, $child->parentSpanId);

        $child->end();
        $parent->end();
        $storage->clear();
    }

    public function testSamplerAttributesAppliedToSpan(): void
    {
        // Create a sampler that adds attributes
        $customSampler = new class implements \KaririCode\Observability\Contract\Sampler {
            public function shouldSample(
                string $traceId,
                string $name,
                SpanKind $kind,
                ?\KaririCode\Observability\Core\Tracing\SpanContext $parentContext = null,
            ): \KaririCode\Observability\Core\Sampling\SamplingResult {
                return new \KaririCode\Observability\Core\Sampling\SamplingResult(
                    \KaririCode\Observability\Core\Sampling\SamplingDecision::RecordAndSample,
                    ['sampler.name' => 'custom', 'sampler.rate' => '0.42'],
                );
            }

            public function description(): string
            {
                return 'CustomSampler';
            }
        };

        $tracer = new TracerImpl(options: new TracerOptions(sampler: $customSampler));
        $span = $tracer->startSpan('test');

        $this->assertInstanceOf(SpanImpl::class, $span);
        $attrs = $span->attributes;
        $this->assertSame('custom', $attrs['sampler.name']);
        $this->assertSame('0.42', $attrs['sampler.rate']);

        $span->end();
    }
}
