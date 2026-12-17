<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Tracing\NoopSpan;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\SpanOptions;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NoopSpanAndLimitsTest extends TestCase
{
    // ── NoopSpan ─────────────────────────────────────────────────────────

    #[Test]
    public function noopSpanIdentity(): void
    {
        $ctx = SpanContext::create();
        $span = new NoopSpan($ctx, 'test-op', SpanKind::Client);

        $this->assertSame($ctx->traceId, $span->traceId);
        $this->assertSame($ctx->spanId, $span->spanId);
        $this->assertSame('test-op', $span->name);
        $this->assertSame(SpanKind::Client, $span->kind);
    }

    #[Test]
    public function noopSpanDoesNotRecord(): void
    {
        $ctx = SpanContext::create();
        $span = new NoopSpan($ctx, 'test');

        $this->assertFalse($span->isRecording());
        $this->assertSame(0, $span->durationNanoseconds());
    }

    #[Test]
    public function noopSpanMutationsAreNoOps(): void
    {
        $ctx = SpanContext::create();
        $span = new NoopSpan($ctx, 'test');

        $result = $span->setAttribute('key', 'value');
        $this->assertSame($span, $result);

        $result = $span->addEvent('event');
        $this->assertSame($span, $result);

        $result = $span->recordException(new \RuntimeException('test'));
        $this->assertSame($span, $result);

        $result = $span->setStatus(SpanStatus::Error, 'fail');
        $this->assertSame($span, $result);

        $span->end(); // No-op, no exception
    }

    // ── SpanLimits on SpanImpl ───────────────────────────────────────────

    #[Test]
    public function spanImplRespectsMaxAttributes(): void
    {
        $limits = new SpanLimits(maxAttributes: 3);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(limits: $limits));

        $span->setAttribute('a', '1');
        $span->setAttribute('b', '2');
        $span->setAttribute('c', '3');
        $span->setAttribute('d', '4'); // Should be silently dropped

        $this->assertCount(3, $span->attributes);
        $this->assertArrayNotHasKey('d', $span->attributes);
    }

    #[Test]
    public function spanImplAllowsUpdatingExistingAttribute(): void
    {
        $limits = new SpanLimits(maxAttributes: 2);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(limits: $limits));

        $span->setAttribute('a', '1');
        $span->setAttribute('b', '2');
        $span->setAttribute('a', 'updated'); // Update existing — allowed

        $this->assertSame('updated', $span->attributes['a']);
    }

    #[Test]
    public function spanImplRespectsMaxEvents(): void
    {
        $limits = new SpanLimits(maxEvents: 2);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(limits: $limits));

        $span->addEvent('e1');
        $span->addEvent('e2');
        $span->addEvent('e3'); // Dropped

        $this->assertCount(2, $span->events);
    }

    #[Test]
    public function spanImplTruncatesLongAttributeValues(): void
    {
        $limits = new SpanLimits(maxAttributeValueLength: 10);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(limits: $limits));

        $span->setAttribute('long', 'this is a very long string');
        $this->assertSame('this is a ', $span->attributes['long']);
    }

    #[Test]
    public function spanImplNumericAttributesNotTruncated(): void
    {
        $limits = new SpanLimits(maxAttributeValueLength: 5);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(limits: $limits));

        $span->setAttribute('num', 123456);
        $this->assertSame(123456, $span->attributes['num']);
    }

    // ── Clock injection ──────────────────────────────────────────────────

    #[Test]
    public function spanImplUsesInjectedClock(): void
    {
        $clock = new FrozenClock(startNanos: 1_000_000);
        $ctx = SpanContext::create();
        $span = new SpanImpl($ctx, 'test', SpanKind::Internal, new SpanOptions(clock: $clock));

        $this->assertSame(1_000_000, $span->startNano);

        $clock->advanceNanos(500_000);
        $span->end();

        $this->assertSame(1_500_000, $span->endNano);
        $this->assertSame(500_000, $span->durationNanoseconds());
    }
}
