<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StructuredLoggerTest extends TestCase
{
    #[Test]
    public function logAtMinimumLevel(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Info);
        $logger->addHandler($handler);

        $logger->info('visible');
        $logger->debug('filtered');

        self::assertCount(1, $handler->captured());
        self::assertSame('visible', $handler->captured()[0]->message);
    }

    #[Test]
    public function convenienceMethodsMapToLevel(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug);
        $logger->addHandler($handler);

        $logger->emergency('e');
        $logger->alert('a');
        $logger->critical('c');
        $logger->error('err');
        $logger->warning('w');
        $logger->notice('n');
        $logger->info('i');
        $logger->debug('d');

        self::assertCount(8, $handler->captured());
        self::assertSame(LogLevel::Emergency, $handler->captured()[0]->level);
        self::assertSame(LogLevel::Debug, $handler->captured()[7]->level);
    }

    #[Test]
    public function traceCorrelation(): void
    {
        $tracer = new TracerImpl();
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug, $tracer);
        $logger->addHandler($handler);

        $span = $tracer->startSpan('test');
        $logger->info('correlated');
        $span->end();

        $entry = $handler->captured()[0];
        self::assertNotNull($entry->traceId);
        self::assertNotNull($entry->spanId);
        self::assertSame($span->traceId, $entry->traceId);
    }

    #[Test]
    public function contextPassedThrough(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger();
        $logger->addHandler($handler);

        $logger->info('with context', ['user_id' => 42]);

        self::assertSame(['user_id' => 42], $handler->captured()[0]->context);
    }

    #[Test]
    public function handlerExceptionDoesNotPropagate(): void
    {
        $logger = new StructuredLogger();
        $logger->addHandler(function () {
            throw new \RuntimeException('boom');
        });

        // Must not throw
        $logger->info('safe');
        $this->addToAssertionCount(1); // Reaching this line means nothing escaped
    }

    #[Test]
    public function channelSetInEntry(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(channel: 'payments');
        $logger->addHandler($handler);

        $logger->info('charged');

        self::assertSame('payments', $handler->captured()[0]->channel);
    }
}
