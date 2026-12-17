<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Exception\InvalidTraceContextException;
use PHPUnit\Framework\TestCase;

final class SpanContextTest extends TestCase
{
    public function testCreateGeneratesValidIds(): void
    {
        $context = SpanContext::create();

        self::assertSame(32, strlen($context->traceId));
        self::assertSame(16, strlen($context->spanId));
        self::assertTrue(ctype_xdigit($context->traceId));
        self::assertTrue(ctype_xdigit($context->spanId));
        self::assertNull($context->parentSpanId);
    }

    public function testCreateInheritsParentTraceId(): void
    {
        $parentTraceId = bin2hex(random_bytes(16));
        $parentSpanId = bin2hex(random_bytes(8));

        $context = SpanContext::create($parentTraceId, $parentSpanId);

        self::assertSame($parentTraceId, $context->traceId);
        self::assertSame($parentSpanId, $context->parentSpanId);
        self::assertNotSame($parentSpanId, $context->spanId);
    }

    public function testInvalidTraceIdThrows(): void
    {
        $this->expectException(InvalidTraceContextException::class);
        $this->expectExceptionCode(8200);

        new SpanContext(traceId: 'invalid', spanId: bin2hex(random_bytes(8)));
    }

    public function testInvalidSpanIdThrows(): void
    {
        $this->expectException(InvalidTraceContextException::class);
        $this->expectExceptionCode(8201);

        new SpanContext(traceId: bin2hex(random_bytes(16)), spanId: 'bad');
    }

    public function testTraceparentRoundTrip(): void
    {
        $original = SpanContext::create();
        $header = $original->toTraceparent();

        $restored = SpanContext::fromTraceparent($header);

        self::assertNotNull($restored);
        self::assertSame($original->traceId, $restored->traceId);
        self::assertSame($original->spanId, $restored->spanId);
    }

    public function testFromTraceparentReturnsNullOnInvalid(): void
    {
        self::assertNull(SpanContext::fromTraceparent('garbage'));
        self::assertNull(SpanContext::fromTraceparent('01-abc-def-00'));
    }

    public function testIsSampledReflectsFlags(): void
    {
        $sampled = new SpanContext(bin2hex(random_bytes(16)), bin2hex(random_bytes(8)), traceFlags: 0x01);
        $notSampled = new SpanContext(bin2hex(random_bytes(16)), bin2hex(random_bytes(8)), traceFlags: 0x00);

        self::assertTrue($sampled->isSampled());
        self::assertFalse($notSampled->isSampled());
    }
}
