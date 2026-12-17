<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\Tracing\Propagator\B3Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Core\Tracing\SpanContext;
use PHPUnit\Framework\TestCase;

final class PropagatorTest extends TestCase
{
    // ── W3CTraceContext ──────────────────────────────────────────────────

    public function testW3CInjectAndExtractRoundTrip(): void
    {
        $ctx = SpanContext::create();
        $propagator = new W3CTraceContext();

        $carrier = $propagator->inject($ctx);
        $this->assertArrayHasKey('traceparent', $carrier);

        $extracted = $propagator->extract($carrier);
        $this->assertNotNull($extracted);
        $this->assertSame($ctx->traceId, $extracted->traceId);
        $this->assertSame($ctx->spanId, $extracted->spanId);
    }

    public function testW3CInjectIncludesTraceState(): void
    {
        $ctx = new SpanContext(
            bin2hex(random_bytes(16)),
            bin2hex(random_bytes(8)),
            traceState: 'vendor=test,congo=t61rcWkgMzE',
        );
        $propagator = new W3CTraceContext();

        $carrier = $propagator->inject($ctx);
        $this->assertSame('vendor=test,congo=t61rcWkgMzE', $carrier['tracestate']);
    }

    public function testW3CExtractFromServerGlobals(): void
    {
        $ctx = SpanContext::create();
        $propagator = new W3CTraceContext();
        $traceparent = $ctx->toTraceparent();

        // Simulating $_SERVER style headers
        $extracted = $propagator->extract(['HTTP_TRACEPARENT' => $traceparent]);
        $this->assertNotNull($extracted);
        $this->assertSame($ctx->traceId, $extracted->traceId);
    }

    public function testW3CExtractReturnsNullOnMissingHeader(): void
    {
        $propagator = new W3CTraceContext();
        $this->assertNull($propagator->extract([]));
    }

    // ── B3Propagator ─────────────────────────────────────────────────────

    public function testB3SingleHeaderInjectAndExtract(): void
    {
        $ctx = SpanContext::create();
        $propagator = new B3Propagator();

        $carrier = $propagator->inject($ctx);
        $this->assertArrayHasKey('b3', $carrier);

        $extracted = $propagator->extract($carrier);
        $this->assertNotNull($extracted);
        $this->assertSame($ctx->traceId, $extracted->traceId);
        $this->assertSame($ctx->spanId, $extracted->spanId);
    }

    public function testB3InjectIncludesParentSpanId(): void
    {
        $ctx = new SpanContext(
            bin2hex(random_bytes(16)),
            bin2hex(random_bytes(8)),
            parentSpanId: 'abc123def4567890',
        );
        $propagator = new B3Propagator();

        $carrier = $propagator->inject($ctx);
        $this->assertStringContainsString('-abc123def4567890', $carrier['b3']);
    }

    public function testB3MultiHeaderExtract(): void
    {
        $traceId = bin2hex(random_bytes(16));
        $spanId = bin2hex(random_bytes(8));

        $propagator = new B3Propagator();
        $extracted = $propagator->extract([
            'X-B3-TraceId' => $traceId,
            'X-B3-SpanId'  => $spanId,
        ]);

        $this->assertNotNull($extracted);
        $this->assertSame($traceId, $extracted->traceId);
        $this->assertSame($spanId, $extracted->spanId);
    }

    public function testB3Pads64BitTraceId(): void
    {
        $shortTraceId = bin2hex(random_bytes(8)); // 16 chars
        $spanId = bin2hex(random_bytes(8));

        $propagator = new B3Propagator();
        $extracted = $propagator->extract([
            'X-B3-TraceId' => $shortTraceId,
            'X-B3-SpanId'  => $spanId,
        ]);

        $this->assertNotNull($extracted);
        $this->assertSame(32, strlen($extracted->traceId));
        $this->assertStringEndsWith($shortTraceId, $extracted->traceId);
    }

    public function testB3ExtractReturnsNullOnMissingHeaders(): void
    {
        $propagator = new B3Propagator();
        $this->assertNull($propagator->extract([]));
    }

    public function testB3ExtractReturnsNullOnInvalidSingleHeader(): void
    {
        $propagator = new B3Propagator();
        $this->assertNull($propagator->extract(['b3' => 'invalid']));
    }
}
