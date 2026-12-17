<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging\Formatter;

use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Log timestamps were hrtime()-based and rendered near 1970. */
final class JsonFormatterTimestampTest extends TestCase
{
    #[Test]
    public function entriesAreStampedWithWallClockTime(): void
    {
        self::assertEqualsWithDelta(microtime(true), LogEntry::create(LogLevel::Info, 'now')->timestamp, 5.0);
    }

    #[Test]
    public function renderedTimestampIsCurrentUtc(): void
    {
        $decoded = json_decode(new JsonFormatter()->format(LogEntry::create(LogLevel::Info, 'now')), true, 512, JSON_THROW_ON_ERROR);
        $timestamp = is_array($decoded) ? ($decoded['@timestamp'] ?? null) : null;
        self::assertIsString($timestamp);
        self::assertStringEndsWith('Z', $timestamp);

        $parsed = new \DateTimeImmutable($timestamp);
        self::assertEqualsWithDelta(time(), $parsed->getTimestamp(), 5);
    }
}
