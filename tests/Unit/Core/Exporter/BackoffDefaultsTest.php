<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
use KaririCode\Observability\Exception\InvalidSettingException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine;
use Random\Randomizer;

/**
 * Exact delays of the built-in policy: an engine whose nextFloat() is 0.5
 * removes the jitter, so the nominal schedule is visible.
 */
final class BackoffDefaultsTest extends TestCase
{
    #[Test]
    public function defaultsAreTwoRetriesFromTenMillisecondsCappedAtTenSeconds(): void
    {
        $policy = new ExponentialBackoffPolicy(randomizer: self::noJitter());
        $error = new \RuntimeException();

        self::assertSame([true, true, false], [$policy->shouldRetry($error, 1), $policy->shouldRetry($error, 2), $policy->shouldRetry($error, 3)]);
        self::assertSame([10, 20, 40, 10_000], array_map(static fn(int $attempt): int => $policy->delayMilliseconds($error, $attempt), [1, 2, 3, 40]));
    }

    #[Test]
    public function jitterStaysWithinAQuarterOfTheNominalDelay(): void
    {
        $low = new ExponentialBackoffPolicy(baseDelayMs: 100, randomizer: self::fixed("\x00\x00\x00\x00\x00\x00\x00\x00"));
        $high = new ExponentialBackoffPolicy(baseDelayMs: 100, randomizer: self::fixed("\xff\xff\xff\xff\xff\xff\xff\xff"));

        self::assertSame(75, $low->delayMilliseconds(new \RuntimeException(), 1));
        self::assertSame(125, $high->delayMilliseconds(new \RuntimeException(), 1));
    }

    #[Test]
    public function boundaryValuesAreAccepted(): void
    {
        $policy = new ExponentialBackoffPolicy(maxRetries: 0, baseDelayMs: 0, maxDelayMs: 0, randomizer: self::noJitter());

        self::assertFalse($policy->shouldRetry(new \RuntimeException(), 1));
        self::assertSame(0, $policy->delayMilliseconds(new \RuntimeException(), 5));
        self::assertSame(50, new ExponentialBackoffPolicy(baseDelayMs: 50, maxDelayMs: 50, randomizer: self::noJitter())->delayMilliseconds(new \RuntimeException(), 9));
    }

    #[Test]
    public function negativeRetriesAreRejected(): void
    {
        $this->expectException(InvalidSettingException::class);
        $this->expectExceptionCode(8208);

        new ExponentialBackoffPolicy(maxRetries: -1);
    }

    #[Test]
    public function negativeBaseDelayIsRejected(): void
    {
        $this->expectException(InvalidSettingException::class);

        new ExponentialBackoffPolicy(baseDelayMs: -1, maxDelayMs: 10);
    }

    private static function noJitter(): Randomizer
    {
        return self::fixed("\x00\x00\x00\x00\x00\x00\x00\x80");
    }

    private static function fixed(string $bytes): Randomizer
    {
        return new Randomizer(new class ($bytes) implements Engine {
            public function __construct(private readonly string $bytes) {}

            public function generate(): string
            {
                return $this->bytes;
            }
        });
    }
}
