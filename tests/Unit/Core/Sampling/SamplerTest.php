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
use KaririCode\Observability\Exception\InvalidSamplingRatioException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SamplerTest extends TestCase
{
    #[Test]
    public function samplingResultDrop(): void
    {
        $result = SamplingResult::drop();
        $this->assertFalse($result->isRecording());
        $this->assertFalse($result->isSampled());
        $this->assertSame(SamplingDecision::Drop, $result->decision);
    }

    #[Test]
    public function samplingResultRecordOnly(): void
    {
        $result = SamplingResult::recordOnly();
        $this->assertTrue($result->isRecording());
        $this->assertFalse($result->isSampled());
    }

    #[Test]
    public function samplingResultRecordAndSample(): void
    {
        $result = SamplingResult::recordAndSample();
        $this->assertTrue($result->isRecording());
        $this->assertTrue($result->isSampled());
    }

    #[Test]
    public function samplingResultCarriesAttributes(): void
    {
        $result = new SamplingResult(SamplingDecision::RecordAndSample, ['key' => 'value'], 'vendor=test');
        $this->assertSame(['key' => 'value'], $result->attributes);
        $this->assertSame('vendor=test', $result->traceState);
    }

    #[Test]
    public function alwaysOnSamplerAcceptsEverything(): void
    {
        $sampler = new AlwaysOnSampler();
        $result = $sampler->shouldSample('a' . str_repeat('0', 31), 'test', SpanKind::Internal);
        $this->assertTrue($result->isSampled());
        $this->assertSame('AlwaysOnSampler', $sampler->description());
    }

    #[Test]
    public function alwaysOffSamplerDropsEverything(): void
    {
        $sampler = new AlwaysOffSampler();
        $result = $sampler->shouldSample('a' . str_repeat('0', 31), 'test', SpanKind::Server);
        $this->assertFalse($result->isRecording());
        $this->assertSame('AlwaysOffSampler', $sampler->description());
    }

    #[Test]
    public function ratioSamplerFullRateAcceptsAll(): void
    {
        $sampler = new TraceIdRatioSampler(1.0);
        for ($i = 0; $i < 50; $i++) {
            $traceId = bin2hex(random_bytes(16));
            $this->assertTrue($sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled());
        }
    }

    #[Test]
    public function ratioSamplerZeroRateDropsAll(): void
    {
        $sampler = new TraceIdRatioSampler(0.0);
        for ($i = 0; $i < 50; $i++) {
            $traceId = bin2hex(random_bytes(16));
            $this->assertFalse($sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isRecording());
        }
    }

    #[Test]
    public function ratioSamplerDeterministicForSameTraceId(): void
    {
        $sampler = new TraceIdRatioSampler(0.5);
        $traceId = bin2hex(random_bytes(16));
        $first = $sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled();

        for ($i = 0; $i < 20; $i++) {
            $this->assertSame($first, $sampler->shouldSample($traceId, 'op', SpanKind::Internal)->isSampled());
        }
    }

    #[Test]
    public function ratioSamplerRejectsInvalidRatio(): void
    {
        $this->expectException(InvalidSamplingRatioException::class);
        new TraceIdRatioSampler(1.5);
    }

    #[Test]
    public function parentBasedDelegatesRootToRootSampler(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOnSampler());
        $result = $sampler->shouldSample(bin2hex(random_bytes(16)), 'op', SpanKind::Internal);
        $this->assertTrue($result->isSampled());
    }

    #[Test]
    public function parentBasedFollowsSampledParent(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOffSampler());
        $parent = SpanContext::create();
        $result = $sampler->shouldSample($parent->traceId, 'child', SpanKind::Internal, $parent);
        $this->assertTrue($result->isSampled());
    }

    #[Test]
    public function parentBasedRespectsUnsampledParent(): void
    {
        $sampler = new ParentBasedSampler(new AlwaysOnSampler());
        $parent = new SpanContext(bin2hex(random_bytes(16)), bin2hex(random_bytes(8)), traceFlags: 0);
        $result = $sampler->shouldSample($parent->traceId, 'child', SpanKind::Internal, $parent);
        $this->assertFalse($result->isRecording());
    }

    #[Test]
    public function parentBasedDescription(): void
    {
        $sampler = new ParentBasedSampler(new TraceIdRatioSampler(0.1));
        $this->assertSame('ParentBased(TraceIdRatioSampler(0.1))', $sampler->description());
    }
}
