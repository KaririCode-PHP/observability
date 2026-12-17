<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Integration\RateLimitedLogger;
use KaririCode\Observability\Tests\Fixture\Resilience\FakeRateLimiter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RateLimitedLoggerTest extends TestCase
{
    private NullHandler $handler;
    private StructuredLogger $inner;

    protected function setUp(): void
    {
        $this->handler = new NullHandler(capture: true);
        $this->inner = new StructuredLogger(LogLevel::Debug);
        $this->inner->addHandler($this->handler);
    }

    #[Test]
    public function passesThroughUnderTheLimit(): void
    {
        $logger = new RateLimitedLogger($this->inner, rate: new LogRate(100.0, 10.0));

        for ($i = 0; $i < 5; $i++) {
            $logger->info("message {$i}");
        }

        self::assertCount(5, $this->handler->captured());
        self::assertSame(0, $logger->droppedCount);
    }

    #[Test]
    public function dropsOnceTheBucketIsEmpty(): void
    {
        $logger = new RateLimitedLogger($this->inner, rate: new LogRate(0.001, 3.0), clock: new FrozenClock());

        for ($i = 0; $i < 10; $i++) {
            $logger->debug("message {$i}");
        }

        self::assertCount(3, $this->handler->captured());
        self::assertSame(7, $logger->droppedCount);
    }

    #[Test]
    public function errorAndAboveAreNeverDropped(): void
    {
        $logger = new RateLimitedLogger($this->inner, rate: new LogRate(0.001, 1.0), clock: new FrozenClock());

        $logger->info('consumes the only token');
        $logger->notice('dropped');
        $logger->warning('dropped');
        $logger->error('kept');
        $logger->critical('kept');
        $logger->alert('kept');
        $logger->emergency('kept');
        $logger->log(LogLevel::Error, 'kept');

        self::assertCount(6, $this->handler->captured());
        self::assertSame(2, $logger->droppedCount);
    }

    #[Test]
    public function ecosystemLimiterDecides(): void
    {
        $limiter = new FakeRateLimiter(allowed: false);
        $logger = new RateLimitedLogger($this->inner, rateLimiter: $limiter);

        $logger->info('denied by the limiter');
        $logger->error('errors bypass the limiter');

        self::assertCount(1, $this->handler->captured());
    }

    #[Test]
    public function failingLimiterFailsOpen(): void
    {
        $limiter = new FakeRateLimiter(unreachable: true);
        $logger = new RateLimitedLogger($this->inner, rateLimiter: $limiter);

        $logger->info('still logged');

        self::assertCount(1, $this->handler->captured());
    }
}
