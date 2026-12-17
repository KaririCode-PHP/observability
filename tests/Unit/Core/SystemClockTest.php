<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core;

use KaririCode\Observability\Core\SystemClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** OTLP *_time_unix_nano fields are nanoseconds since the Unix epoch. */
final class SystemClockTest extends TestCase
{
    #[Test]
    public function nanotimeIsUnixEpochNanoseconds(): void
    {
        $clock = new SystemClock();
        $wallClockNs = (int) (microtime(true) * 1_000_000_000);

        self::assertLessThan(50_000_000, abs($clock->nanotime() - $wallClockNs));
    }

    #[Test]
    public function nanotimeNeverGoesBackwards(): void
    {
        $clock = new SystemClock();
        $previous = $clock->nanotime();

        for ($i = 0; $i < 1_000; $i++) {
            $current = $clock->nanotime();
            self::assertGreaterThanOrEqual($previous, $current);
            $previous = $current;
        }
    }
}
