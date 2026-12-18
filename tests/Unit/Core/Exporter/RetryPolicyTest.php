<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Core\Exporter\BatchExporter;
use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
use KaririCode\Observability\Core\Exporter\ExportRetrier;
use KaririCode\Observability\Exception\ExportFailedException;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Built-in RetryPolicy and the retrier the batch exporters share, against
 * the contract 2.10 semantics: `$attempt` counts the failed calls so far.
 */
final class RetryPolicyTest extends TestCase
{
    #[Test]
    public function theBuiltInPolicyRetriesUpToItsLimitWithBoundedJitter(): void
    {
        $policy = new ExponentialBackoffPolicy(maxRetries: 3, baseDelayMs: 100, maxDelayMs: 300, randomizer: new Randomizer(new Mt19937(1)));
        $error = ExportFailedException::reportedBy('X');

        self::assertSame([true, true, true, false], array_map(static fn(int $attempt): bool => $policy->shouldRetry($error, $attempt), [1, 2, 3, 4]));
        foreach ([1 => [75, 125], 2 => [150, 250], 3 => [225, 375], 30 => [225, 375]] as $attempt => [$low, $high]) {
            $delay = $policy->delayMilliseconds($error, $attempt);
            self::assertGreaterThanOrEqual($low, $delay, "attempt {$attempt}");
            self::assertLessThanOrEqual($high, $delay, "attempt {$attempt}");
        }
    }

    #[Test]
    public function invalidSettingsAreRejectedAtConstruction(): void
    {
        $this->expectException(InvalidSettingException::class);
        $this->expectExceptionCode(8208);

        new ExponentialBackoffPolicy(maxRetries: 1, baseDelayMs: 500, maxDelayMs: 100);
    }

    #[Test]
    public function theRetrierHandsFalseReturnsToThePolicyAsExportFailures(): void
    {
        $policy = new class implements RetryPolicy {
            /** @var list<array{class-string, int}> */
            public array $seen = [];

            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                $this->seen[] = [$error::class, $attempt];

                return $attempt < 2;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 5 * $attempt;
            }
        };
        $waits = [];
        $calls = 0;
        $retrier = new ExportRetrier($policy, static function (int $milliseconds) use (&$waits): void {
            $waits[] = $milliseconds;
        });

        $exported = $retrier->run(static function () use (&$calls): bool {
            return ++$calls === 1 ? false : throw new \RuntimeException('timeout');
        }, 'Spy');

        self::assertFalse($exported);
        self::assertSame(2, $calls);
        self::assertSame([[ExportFailedException::class, 1], [\RuntimeException::class, 2]], $policy->seen);
        self::assertSame([5], $waits);
    }

    #[Test]
    public function batchExporterUsesAnInjectedEcosystemPolicy(): void
    {
        $never = new class implements RetryPolicy {
            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                return false;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 0;
            }
        };
        $spy = new SpyExporter(succeeds: false);

        $exporter = new BatchExporter($spy, batchSize: 1, retryPolicy: $never, sleep: static function (int $milliseconds): void {});

        self::assertFalse($exporter->export(['span']));
        self::assertSame(1, $spy->exportCalls, 'A policy that declines means exactly one attempt');
    }
}
