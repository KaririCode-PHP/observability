<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Sampling;

use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
use KaririCode\Observability\Core\Sampling\SamplingDecision;
use KaririCode\Observability\Core\Sampling\SamplingResult;
use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;

final class SamplerTest extends TestCase
{
    public function testSamplingResultDrop(): void
    {
        $result = SamplingResult::drop();
        $this->assertFalse($result->isRecording());
        $this->assertFalse($result->isSampled());
        $this->assertSame(SamplingDecision::Drop, $result->decision);
    }

    public function testSamplingResultRecordOnly(): void
    {
        $result = SamplingResult::recordOnly();
        $this->assertTrue($result->isRecording());
        $this->assertFalse($result->isSampled());
    }

    public function testSamplingResultRecordAndSample(): void
    {
        $result = SamplingResult::recordAndSample();
        $this->assertTrue($result->isRecording());
        $this->assertTrue($result->isSampled());
    }

    public function testSamplingResultCarriesAttributes(): void
    {
        $result = new SamplingResult(SamplingDecision::RecordAndSample, ['key' => 'value'], 'vendor=test');
        $this->assertSame(['key' => 'value'], $result->attributes);
        $this->assertSame('vendor=test', $result->traceState);
    }

    public function testAlwaysOnSamplerAcceptsEverything(): void
    {
        $sampler = new AlwaysOnSampler();
        $result = $sampler->shouldSample('a' . str_repeat('0', 31), 'test', SpanKind::Internal);
        $this->assertTrue($result->isSampled());
        $this->assertSame('AlwaysOnSampler', $sampler->description());
    }

    public function testAlwaysOffSamplerDropsEverything(): void
    {
        $sampler = new AlwaysOffSampler();
        $result = $sampler->shouldSample('a' . str_repeat('0', 31), 'test', SpanKind::Server);
        $this->assertFalse($result->isRecording());
        $this->assertSame('AlwaysOffSampler', $sampler->description());
    }

    public function testRatioSamplerFullRateAcceptsAll(): void
    {
        $sampler = new TraceIdRatioSampler(1.0);
        for ($i = 0; $i < 50; $i++) {
            $traceId = bin2hex(random_bytes(16));
            $this->assertTrue($sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled());
        }
    }

    public function testRatioSamplerZeroRateDropsAll(): void
    {
        $sampler = new TraceIdRatioSampler(0.0);
        for ($i = 0; $i < 50; $i++) {
            $traceId = bin2hex(random_bytes(16));
            $this->assertFalse($sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isRecording());
        }
    }

    public function testRatioSamplerDeterministicForSameTraceId(): void
    {
        $sampler = new TraceIdRatioSampler(0.5);
        $traceId = bin2hex(random_bytes(16));
        $first = $sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled();

        for ($i = 0; $i < 20; $i++) {
            $this->assertSame($first, $sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled());
        }
    }

    public function testRatioSamplerRejectsInvalidRatio(): void
    {
        $this->expectException(ConfigurationException::class);
        new TraceIdRatioSampler(1.5);
    }

    public function testParentBasedDelegatesRootToRootSampler(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOnSampler());
        $result = $sampler->shouldSample(bin2hex(random_bytes(16)), 'op', SpanKind::Internal);
        $this->assertTrue($result->isSampled());
    }

    public function testParentBasedFollowsSampledParent(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOffSampler());
        $parent = SpanContext::create();
        $result = $sampler->shouldSample($parent->traceId, 'child', SpanKind::Internal, $parent);
        $this->assertTrue($result->isSampled());
    }

    public function testParentBasedRespectsUnsampledParent(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOnSampler());
        $parent = new SpanContext(bin2hex(random_bytes(16)), bin2hex(random_bytes(8)), traceFlags: 0);
        $result = $sampler->shouldSample($parent->traceId, 'child', SpanKind::Internal, $parent);
        $this->assertFalse($result->isRecording());
    }

    public function testParentBasedDescription(): void
    {
        $sampler = new ParentBasedSampler(new TraceIdRatioSampler(0.1));
        $this->assertSame('ParentBased(TraceIdRatioSampler(0.1))', $sampler->description());
    }
}
