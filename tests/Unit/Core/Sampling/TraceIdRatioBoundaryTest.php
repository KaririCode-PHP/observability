<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Sampling;

use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The ratio sampler keeps a trace when |lower 64 bits| < ratio × 2^63, so
 * every service makes the same decision for the same trace.
 */
final class TraceIdRatioBoundaryTest extends TestCase
{
    /** @return iterable<string, array{float, string, bool}> */
    public static function decisions(): iterable
    {
        yield 'just under half' => [0.5, '3ff0000000000000', true];
        yield 'just over half' => [0.5, '4010000000000000', false];
        yield 'just under a quarter' => [0.25, '1ff0000000000000', true];
        yield 'just over a quarter' => [0.25, '2010000000000000', false];
        yield 'negative value uses its magnitude' => [0.5, 'c000000000000000', false];
        yield 'small negative magnitude' => [0.5, 'f000000000000000', true];
        yield 'minimum integer maps to maximum' => [0.5, '8000000000000000', false];
        yield 'ratio one keeps the largest value' => [1.0, '7fffffffffffffff', true];
        yield 'ratio zero drops even zero' => [0.0, '0000000000000000', false];
    }

    #[DataProvider('decisions')]
    #[Test]
    public function decisionFollowsTheLower64Bits(float $ratio, string $lowerBits, bool $sampled): void
    {
        $result = new TraceIdRatioSampler($ratio)->shouldSample('aaaaaaaaaaaaaaaa' . $lowerBits, 'op', SpanKind::Internal);

        self::assertSame($sampled, $result->isSampled());
    }

    #[Test]
    public function anUnparsableTraceIdCountsAsZero(): void
    {
        self::assertTrue(new TraceIdRatioSampler(0.01)->shouldSample('not-hex', 'op', SpanKind::Internal)->isSampled());
    }

    #[Test]
    public function descriptionNamesTheRatio(): void
    {
        self::assertSame('TraceIdRatioSampler(0.25)', new TraceIdRatioSampler(0.25)->description());
    }
}
