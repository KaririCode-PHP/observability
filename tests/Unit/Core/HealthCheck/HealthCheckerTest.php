<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\HealthCheck;

use KaririCode\Observability\Contract\HealthCheck;
use KaririCode\Observability\Core\HealthCheck\Check\CacheCheck;
use KaririCode\Observability\Core\HealthCheck\Check\DatabaseCheck;
use KaririCode\Observability\Core\HealthCheck\HealthChecker;
use KaririCode\Observability\Core\HealthCheck\HealthReport;
use KaririCode\Observability\Core\HealthCheck\HealthResult;
use KaririCode\Observability\Enum\HealthStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HealthCheckerTest extends TestCase
{
    #[Test]
    public function reportIsHealthyWhenEveryCheckPasses(): void
    {
        $checker = new HealthChecker();
        $checker->register('db', static fn(): HealthResult => HealthResult::healthy());
        $checker->register('cache', new class implements HealthCheck {
            public function check(): HealthResult
            {
                return HealthResult::healthy('warm');
            }
        });

        $report = $checker->run();

        self::assertSame(HealthStatus::Healthy, $report->status);
        self::assertTrue($report->isHealthy());
        self::assertSame(['db', 'cache'], array_keys($report->checks));
        self::assertSame('warm', $report->checks['cache']->message);
        self::assertSame([], $report->failures());
    }

    #[Test]
    public function oneFailingCheckMakesTheReportUnhealthy(): void
    {
        $checker = new HealthChecker();
        $checker->register('db', static fn(): HealthResult => HealthResult::healthy());
        $checker->register('queue', static fn(): HealthResult => HealthResult::unhealthy('broker down'));

        $report = $checker->run();

        self::assertSame(HealthStatus::Unhealthy, $report->status);
        self::assertSame(['queue'], array_keys($report->failures()));
    }

    #[Test]
    public function throwingCheckIsUnhealthyAndDoesNotEscape(): void
    {
        $checker = new HealthChecker();
        $checker->register('db', static fn(): never => throw new \RuntimeException('connection refused'));

        $result = $checker->run()->checks['db'];

        self::assertSame(HealthStatus::Unhealthy, $result->status);
        self::assertSame('connection refused', $result->message);
    }

    #[Test]
    public function callableReturningAnythingElseIsUnhealthy(): void
    {
        $checker = new HealthChecker();
        // @phpstan-ignore argument.type (deliberate contract violation: the checker must survive it)
        $checker->register('legacy', static fn(): bool => true);

        $result = $checker->run()->checks['legacy'];

        self::assertFalse($result->isHealthy());
        self::assertStringContainsString('bool', $result->message);
    }

    #[Test]
    public function everyResultCarriesItsMeasuredDuration(): void
    {
        $checker = new HealthChecker();
        $checker->register('slow', static function (): HealthResult {
            usleep(2_000);

            return HealthResult::healthy();
        });

        self::assertGreaterThanOrEqual(1.0, $checker->run()->checks['slow']->durationMs);
    }

    #[Test]
    public function statusIsDerivedFromTheChecks(): void
    {
        self::assertSame(HealthStatus::Healthy, new HealthReport([])->status);
        self::assertSame(
            HealthStatus::Unhealthy,
            new HealthReport(['a' => HealthResult::healthy(), 'b' => HealthResult::unhealthy('x')])->status,
        );
    }

    #[Test]
    public function databaseCheckRunsSelectOne(): void
    {
        self::assertTrue(new DatabaseCheck(new \PDO('sqlite::memory:'))->check()->isHealthy());
    }

    #[Test]
    public function cacheCheckCompletesTheRoundTripAndCleansUp(): void
    {
        /** @var array<string, string> $store */
        $store = [];
        $check = new CacheCheck(
            static function (string $key, string $value, int $ttl) use (&$store): bool {
                $store[$key] = $value;

                return true;
            },
            static function (string $key) use (&$store): mixed {
                return $store[$key] ?? null;
            },
            static function (string $key) use (&$store): bool {
                unset($store[$key]);

                return true;
            },
        );

        self::assertTrue($check->check()->isHealthy());
        self::assertSame([], $store);
    }

    #[Test]
    public function cacheCheckReportsAFailedWrite(): void
    {
        $check = new CacheCheck(
            static fn(string $key, string $value, int $ttl): bool => false,
            static fn(string $key): mixed => null,
            static fn(string $key): bool => true,
        );

        $result = $check->check();

        self::assertFalse($result->isHealthy());
        self::assertSame('Cache SET failed', $result->message);
    }
}
