<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanOptions;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpanTest extends TestCase
{
    /** @param (\Closure(Span): void)|null $onEnd */
    private function createSpan(?\Closure $onEnd = null): Span
    {
        return new Span(SpanContext::create(), 'test.span', SpanKind::Internal, new SpanOptions(onEnd: $onEnd));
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
    #[Group('fail-closed')]
    public function anEventNeverWritesThroughTheReferencesOfTheCaller(): void
    {
        $caller = ['password' => 'hunter2'];

        $span = $this->createSpan()->addEvent('login', ['password' => &$caller['password']]);

        self::assertSame(['password' => '[SECRET_REDACTED]'], $span->events[0]['attributes']);
        self::assertSame('hunter2', implode('', $caller));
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
        $span = $this->createSpan(function (Span $s) use (&$captured) {
            $captured = $s;
        });
        $span->end();
        self::assertSame($span, $captured);
    }
}
