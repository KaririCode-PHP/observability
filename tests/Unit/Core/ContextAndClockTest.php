<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core;

use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Exception\ContextSlotException;
use KaririCode\Observability\ValueObject\RequestId;
use PHPUnit\Framework\TestCase;

final class ContextAndClockTest extends TestCase
{
    // ── SystemClock ──────────────────────────────────────────────────────

    public function testSystemClockNow(): void
    {
        $clock = new SystemClock();
        $now = $clock->now();
        $this->assertInstanceOf(\DateTimeImmutable::class, $now);
    }

    public function testSystemClockNanotimeIsMonotonic(): void
    {
        $clock = new SystemClock();
        $a = $clock->nanotime();
        $b = $clock->nanotime();
        $this->assertGreaterThanOrEqual($a, $b);
    }

    // ── FrozenClock ──────────────────────────────────────────────────────

    public function testFrozenClockReturnsFixedTime(): void
    {
        $fixed = new \DateTimeImmutable('2025-06-15T12:00:00Z');
        $clock = new FrozenClock($fixed, 5_000_000);

        $this->assertSame('2025-06-15T12:00:00+00:00', $clock->now()->format('c'));
        $this->assertSame(5_000_000, $clock->nanotime());
    }

    public function testFrozenClockAdvance(): void
    {
        $clock = new FrozenClock();
        $clock->advanceNanos(100_000);
        $this->assertSame(1_000_100_000, $clock->nanotime());

        $clock->advance(new \DateInterval('PT1H'));
        $this->assertSame('2025-01-01T01:00:00+00:00', $clock->now()->format('c'));
    }

    // ── FiberContextStorage (contract ContextStorage) ────────────────────

    public function testStoreFindAndClearInTheMainContext(): void
    {
        $storage = new FiberContextStorage();
        $context = new SpanContext(str_repeat('ab', 16), str_repeat('cd', 8));

        $this->assertNull($storage->find(SpanContext::class));
        $storage->store(SpanContext::class, $context);
        $this->assertSame($context, $storage->find(SpanContext::class));

        $storage->clear();
        $this->assertNull($storage->find(SpanContext::class));
    }

    public function testEachFiberHasItsOwnSlots(): void
    {
        $storage = new FiberContextStorage();
        $main = RequestId::fromHeader('main') ?? self::fail('valid ID');
        $storage->store(RequestId::class, $main);
        $seenInFiber = [];

        $fiber = new \Fiber(static function () use ($storage, &$seenInFiber): void {
            $seenInFiber[] = $storage->find(RequestId::class);
            $storage->store(RequestId::class, RequestId::fromHeader('fiber') ?? throw new \LogicException());
            \Fiber::suspend();
            $seenInFiber[] = $storage->find(RequestId::class)?->value;
        });
        $fiber->start();
        $mainWhileSuspended = $storage->find(RequestId::class);
        $fiber->resume();

        $this->assertSame([null, 'fiber'], $seenInFiber);
        $this->assertSame($main, $mainWhileSuspended);
    }

    public function testAFinishedFiberReleasesItsContext(): void
    {
        $storage = new FiberContextStorage();
        $fiber = new \Fiber(static function () use ($storage): void {
            $storage->store(RequestId::class, RequestId::generate());
        });
        $fiber->start();
        $probe = \WeakReference::create($fiber);

        unset($fiber);

        $this->assertNull($probe->get(), 'The WeakMap must not keep a finished fiber alive');
    }

    public function testStoringAValueOfAnotherTypeFailsAtOnce(): void
    {
        $this->expectException(ContextSlotException::class);
        $this->expectExceptionCode(8209);

        new FiberContextStorage()->store(SpanContext::class, new \stdClass());
    }
}
