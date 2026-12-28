<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\Processor\FingerprintProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Group;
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
        $tracer = new Tracer();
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

    /** What the processor would have done is unknown, redaction included: nothing of the entry is written. */
    #[Test]
    #[Group('fail-closed')]
    public function aProcessorThatThrowsWithholdsTheEntryAndDoesNotReachTheCaller(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(channel: 'payments', clock: new FrozenClock(startNanos: 5_000_000_000));
        $logger->addProcessor(new class implements LogProcessor {
            #[\Override]
            public function process(LogEntry $entry): LogEntry
            {
                throw new \LogicException('password=hunter2');
            }
        });
        $logger->addProcessor(new FingerprintProcessor());
        $logger->addHandler($handler);

        $entry = $logger->record(LogLevel::Error, 'login password=hunter2', ['password' => 'hunter2']);

        self::assertSame([$entry], $handler->captured());
        self::assertSame('Log entry withheld: a processor failed.', $entry?->message);
        self::assertSame(['processor', 'exception', 'log.fingerprint'], array_keys($entry->context));
        self::assertSame([LogProcessor::class . '@anonymous', 'LogicException'], [$entry->context['processor'], $entry->context['exception']]);
        self::assertSame([LogLevel::Error, 'payments', 5.0], [$entry->level, $entry->channel, $entry->timestamp]);
        self::assertStringNotContainsString('hunter2', serialize($entry));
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
