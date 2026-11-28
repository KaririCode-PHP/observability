<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Enum\CircuitState;
use KaririCode\Observability\Integration\CircuitBreakingExporter;
use KaririCode\Observability\Tests\Fixtures\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixtures\Resilience\FakeCircuitBreaker;
use PHPUnit\Framework\TestCase;

final class CircuitBreakingExporterTest extends TestCase
{
    public function testClosedCircuitDelegates(): void
    {
        $spy = new SpyExporter();
        $breaker = new CircuitBreakingExporter($spy, thresholds: new BreakerThresholds(3));

        self::assertTrue($breaker->export(['a']));
        self::assertSame(CircuitState::Closed, $breaker->state);
        self::assertSame(1, $spy->exportCalls);
    }

    public function testOpensAfterThresholdAndFastFailsWithoutIo(): void
    {
        $spy = new SpyExporter(succeeds: false);
        $breaker = new CircuitBreakingExporter($spy, thresholds: new BreakerThresholds(2, 3600));

        $breaker->export(['a']);
        $breaker->export(['b']);

        self::assertSame(CircuitState::Open, $breaker->state);
        self::assertSame(2, $breaker->consecutiveFailures);
        self::assertFalse($breaker->export(['c']));
        self::assertFalse($breaker->flush());
        self::assertSame(2, $spy->exportCalls);
    }

    public function testThrowingDelegateCountsAsFailure(): void
    {
        $breaker = new CircuitBreakingExporter(new SpyExporter(throws: true), thresholds: new BreakerThresholds(1, 3600));

        self::assertFalse($breaker->export(['a']));
        self::assertSame(CircuitState::Open, $breaker->state);
    }

    public function testSuccessfulProbeClosesTheCircuit(): void
    {
        $spy = new SpyExporter(succeeds: false);
        $breaker = new CircuitBreakingExporter($spy, thresholds: new BreakerThresholds(1, 0));

        $breaker->export(['a']);
        self::assertSame(CircuitState::HalfOpen, $breaker->state);

        $spy->succeeds = true;

        self::assertTrue($breaker->export(['b']));
        self::assertSame(CircuitState::Closed, $breaker->state);
        self::assertSame(0, $breaker->consecutiveFailures);
    }

    public function testFailedProbeKeepsTheCircuitTripped(): void
    {
        $breaker = new CircuitBreakingExporter(new SpyExporter(succeeds: false), thresholds: new BreakerThresholds(1, 0));

        $breaker->export(['a']);

        self::assertFalse($breaker->export(['b']));
        self::assertSame(2, $breaker->consecutiveFailures);
        self::assertNotSame(CircuitState::Closed, $breaker->state);
    }

    public function testCooldownIsMeasuredWithTheInjectedClock(): void
    {
        $clock = new FrozenClock(startNanos: 0);
        $breaker = new CircuitBreakingExporter(new SpyExporter(succeeds: false), thresholds: new BreakerThresholds(1, 30), clock: $clock);

        $observed = [];
        $breaker->export(['a']);
        $observed[] = $breaker->state;
        $clock->advanceNanos(29_999_999_999);
        $observed[] = $breaker->state;
        $clock->advanceNanos(1);
        $observed[] = $breaker->state;

        self::assertSame([CircuitState::Open, CircuitState::Open, CircuitState::HalfOpen], $observed);
    }

    public function testFailedProbeReopensForAFullCooldown(): void
    {
        $clock = new FrozenClock(startNanos: 0);
        $spy = new SpyExporter(succeeds: false);
        $breaker = new CircuitBreakingExporter($spy, thresholds: new BreakerThresholds(1, 30), clock: $clock);

        $breaker->export(['a']);
        $clock->advanceNanos(30_000_000_000);
        $probe = $breaker->export(['probe']);
        $afterProbe = $breaker->state;
        $fastFail = $breaker->export(['fast-fail']);
        $callsWhileOpen = $spy->exportCalls;

        $clock->advanceNanos(30_000_000_000);
        $spy->succeeds = true;
        $recovered = $breaker->export(['recovered']);

        self::assertSame(
            [false, CircuitState::Open, false, 2, true, CircuitState::Closed],
            [$probe, $afterProbe, $fastFail, $callsWhileOpen, $recovered, $breaker->state],
        );
    }

    public function testEcosystemBreakerDecidesAndStateIsNull(): void
    {
        $ecosystem = new FakeCircuitBreaker();
        $spy = new SpyExporter();
        $breaker = new CircuitBreakingExporter($spy, $ecosystem);

        self::assertTrue($breaker->export(['a']));
        self::assertTrue($breaker->flush());
        self::assertSame(2, $ecosystem->calls);
        self::assertSame(1, $spy->exportCalls);
        self::assertNull($breaker->state);
    }

    public function testFailedExportReachesTheEcosystemBreakerAsAnException(): void
    {
        $ecosystem = new FakeCircuitBreaker();
        $breaker = new CircuitBreakingExporter(new SpyExporter(succeeds: false), $ecosystem);

        self::assertFalse($breaker->export(['a']));
        self::assertSame(1, $ecosystem->failures, 'A false export must count as a failure');
    }

    public function testRejectedCallDropsTheBatchWithoutCallingTheDelegate(): void
    {
        $spy = new SpyExporter();
        $breaker = new CircuitBreakingExporter($spy, new FakeCircuitBreaker(open: true));

        self::assertFalse($breaker->export(['a']));
        self::assertFalse($breaker->flush());
        self::assertSame(0, $spy->exportCalls);
    }
}
