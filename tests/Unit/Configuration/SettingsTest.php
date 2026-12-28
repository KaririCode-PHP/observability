<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Configuration;

use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Configuration\ObservabilityConfigProvider;
use KaririCode\Observability\Configuration\QueueWorkerOptions;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\ValueObject\RequestId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class SettingsTest extends TestCase
{
    #[Test]
    public function theConfigProviderDeclaresATypeForEveryDefault(): void
    {
        $provider = new ObservabilityConfigProvider();

        self::assertSame('observability', $provider->namespace());
        self::assertSame(array_keys($provider->defaults()), array_keys($provider->schema()));
    }

    /** @return iterable<string, array{\Closure(): object}> */
    public static function outOfRangeSettings(): iterable
    {
        yield 'log rate' => [static fn(): object => new LogRate(perSecond: 0.0)];
        yield 'log burst' => [static fn(): object => new LogRate(burst: 0.5)];
        yield 'breaker threshold' => [static fn(): object => new BreakerThresholds(failureThreshold: 0)];
        yield 'breaker cooldown' => [static fn(): object => new BreakerThresholds(cooldownSeconds: -1)];
        yield 'worker batch' => [static fn(): object => new QueueWorkerOptions(batchSize: 0)];
        yield 'worker poll' => [static fn(): object => new QueueWorkerOptions(pollIntervalMs: 0)];
    }

    /** @param \Closure(): object $build */
    #[DataProvider('outOfRangeSettings')]
    #[Test]
    public function outOfRangeSettingsFailAtConstruction(\Closure $build): void
    {
        $this->expectException(InvalidSettingException::class);
        $this->expectExceptionCode(8208);

        $build();
    }

    #[Group('fail-closed')]
    #[Test]
    public function requestIdsAcceptOnlySafeCharacters(): void
    {
        self::assertSame('a.b_c-9', RequestId::fromHeader('a.b_c-9')?->value);
        self::assertNull(RequestId::fromHeader(''));
        self::assertNull(RequestId::fromHeader(str_repeat('a', 129)));
        self::assertNull(RequestId::fromHeader("id\nforged=1"));
        self::assertNull(RequestId::fromHeader("id\n"));
        self::assertSame(
            RequestId::generate(new Randomizer(new Mt19937(3)))->value,
            RequestId::generate(new Randomizer(new Mt19937(3)))->value,
        );
    }
}
