<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Enum\CircuitState;
use KaririCode\Observability\Integration\CircuitBreakingExporter;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixture\Resilience\FakeCircuitBreaker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CircuitBreakingExporterTest extends TestCase
{
    #[Test]
    public function closedCircuitDelegates(): void
    {
        $spy = new SpyExporter();
        $breaker = new CircuitBreakingExporter($spy, thresholds: new BreakerThresholds(3));

        self::assertTrue($breaker->export(['a']));
        self::assertSame(CircuitState::Closed, $breaker->state);
        self::assertSame(1, $spy->exportCalls);
    }

    #[Test]
    public function opensAfterThresholdAndFastFailsWithoutIo(): void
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

    #[Test]
    public function throwingDelegateCountsAsFailure(): void
    {
        $breaker = new CircuitBreakingExporter(new SpyExporter(throws: true), thresholds: new BreakerThresholds(1, 3600));

        self::assertFalse($breaker->export(['a']));
        self::assertSame(CircuitState::Open, $breaker->state);
    }

    #[Test]
    public function successfulProbeClosesTheCircuit(): void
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

    #[Test]
    public function failedProbeKeepsTheCircuitTripped(): void
    {
        $breaker = new CircuitBreakingExporter(new SpyExporter(succeeds: false), thresholds: new BreakerThresholds(1, 0));

        $breaker->export(['a']);

        self::assertFalse($breaker->export(['b']));
        self::assertSame(2, $breaker->consecutiveFailures);
        self::assertNotSame(CircuitState::Closed, $breaker->state);
    }

    #[Test]
    public function cooldownIsMeasuredWithTheInjectedClock(): void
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

    #[Test]
    public function failedProbeReopensForAFullCooldown(): void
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

    #[Test]
    public function ecosystemBreakerDecidesAndStateIsNull(): void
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

    #[Test]
    public function failedExportReachesTheEcosystemBreakerAsAnException(): void
    {
        $ecosystem = new FakeCircuitBreaker();
        $breaker = new CircuitBreakingExporter(new SpyExporter(succeeds: false), $ecosystem);

        self::assertFalse($breaker->export(['a']));
        self::assertSame(1, $ecosystem->failures, 'A false export must count as a failure');
    }

    #[Test]
    public function rejectedCallDropsTheBatchWithoutCallingTheDelegate(): void
    {
        $spy = new SpyExporter();
        $breaker = new CircuitBreakingExporter($spy, new FakeCircuitBreaker(open: true));

        self::assertFalse($breaker->export(['a']));
        self::assertFalse($breaker->flush());
        self::assertSame(0, $spy->exportCalls);
    }
}
