<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\SpanOptions;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpanImplTest extends TestCase
{
    /** @param (\Closure(SpanImpl): void)|null $onEnd */
    private function createSpan(?\Closure $onEnd = null): SpanImpl
    {
        return new SpanImpl(SpanContext::create(), 'test.span', SpanKind::Internal, new SpanOptions(onEnd: $onEnd));
    }

    #[Test]
    public function newSpanIsRecording(): void
    {
        $span = $this->createSpan();
        self::assertTrue($span->isRecording());
    }

    #[Test]
    public function endStopsRecording(): void
    {
        $span = $this->createSpan();
        $span->end();
        self::assertFalse($span->isRecording());
    }

    #[Test]
    public function doubleEndIsNoop(): void
    {
        $callCount = 0;
        $span = $this->createSpan(function () use (&$callCount) {
            $callCount++;
        });
        $span->end();
        $span->end();
        self::assertSame(1, $callCount);
    }

    #[Test]
    public function attributesRecordedWhileActive(): void
    {
        $span = $this->createSpan();
        $span->setAttribute('key', 'value');
        self::assertSame(['key' => 'value'], $span->attributes);
    }

    #[Test]
    public function attributesIgnoredAfterEnd(): void
    {
        $span = $this->createSpan();
        $span->end();
        $span->setAttribute('key', 'value');
        self::assertSame([], $span->attributes);
    }

    #[Test]
    public function addEvent(): void
    {
        $span = $this->createSpan();
        $span->addEvent('my_event', ['detail' => 42]);
        self::assertCount(1, $span->events);
        self::assertSame('my_event', $span->events[0]['name']);
    }

    #[Test]
    public function recordException(): void
    {
        $span = $this->createSpan();
        $span->recordException(new \RuntimeException('boom'));
        self::assertCount(1, $span->events);
        self::assertSame('exception', $span->events[0]['name']);
    }

    #[Test]
    public function durationNanoseconds(): void
    {
        $span = $this->createSpan();
        usleep(1000); // 1ms
        $span->end();
        self::assertGreaterThan(500_000, $span->durationNanoseconds());
    }

    #[Test]
    public function identityFields(): void
    {
        $span = $this->createSpan();
        self::assertSame('test.span', $span->name);
        self::assertSame(SpanKind::Internal, $span->kind);
        self::assertSame(32, strlen($span->traceId));
        self::assertSame(16, strlen($span->spanId));
    }

    #[Test]
    public function onEndCallbackInvoked(): void
    {
        $captured = null;
        $span = $this->createSpan(function (SpanImpl $s) use (&$captured) {
            $captured = $s;
        });
        $span->end();
        self::assertSame($span, $captured);
    }
}
