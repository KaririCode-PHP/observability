<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging\Processor;

use KaririCode\Observability\Core\Logging\Processor\SamplingProcessor;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The per-message token buckets must not grow without bound in workers. */
final class SamplingProcessorBoundTest extends TestCase
{
    #[Test]
    public function leastRecentlyUsedFingerprintIsEvicted(): void
    {
        $processor = new SamplingProcessor(maxPerSecond: 1.0, maxTrackedMessages: 2);
        $first = LogEntry::create(LogLevel::Info, 'message a');

        self::assertNotNull($processor->process($first));
        self::assertNull($processor->process($first));

        $processor->process(LogEntry::create(LogLevel::Info, 'message b'));
        $processor->process(LogEntry::create(LogLevel::Info, 'message c'));

        self::assertNotNull($processor->process($first), 'evicted fingerprint starts with a full bucket');
    }
}
