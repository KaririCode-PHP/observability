<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Integration\ApplicationLogHandler;
use KaririCode\Observability\Tests\Fixture\Logging\RecordingLogger;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel as PsrLogLevel;

#[CoversClass(ApplicationLogHandler::class)]
final class ApplicationLogHandlerTest extends TestCase
{
    private RecordingLogger $psr;

    protected function setUp(): void
    {
        $this->psr = new RecordingLogger();
    }

    /** @return iterable<string, array{LogLevel, string}> */
    public static function levels(): iterable
    {
        yield 'emergency' => [LogLevel::Emergency, PsrLogLevel::EMERGENCY];
        yield 'alert' => [LogLevel::Alert, PsrLogLevel::ALERT];
        yield 'critical' => [LogLevel::Critical, PsrLogLevel::CRITICAL];
        yield 'error' => [LogLevel::Error, PsrLogLevel::ERROR];
        yield 'warning' => [LogLevel::Warning, PsrLogLevel::WARNING];
        yield 'notice' => [LogLevel::Notice, PsrLogLevel::NOTICE];
        yield 'info' => [LogLevel::Info, PsrLogLevel::INFO];
        yield 'debug' => [LogLevel::Debug, PsrLogLevel::DEBUG];
    }

    #[Test]
    #[DataProvider('levels')]
    public function eachLevelReachesTheApplicationLoggerAsItsPsrName(LogLevel $level, string $psr): void
    {
        new ApplicationLogHandler($this->psr)->handle(new LogEntry(level: $level, message: 'Order placed', context: ['order_id' => 42]));

        self::assertSame([['level' => $psr, 'message' => 'Order placed', 'context' => ['order_id' => 42]]], $this->psr->records);
    }

    #[Test]
    public function anEntryWrittenInASpanCarriesItsTraceAndSpan(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'paid', context: ['amount' => 1999], traceId: '4bf92f3577b34da6a3ce929d0e0e4736', spanId: '00f067aa0ba902b7');

        new ApplicationLogHandler($this->psr)($entry);

        self::assertSame(['amount' => 1999, 'trace_id' => '4bf92f3577b34da6a3ce929d0e0e4736', 'span_id' => '00f067aa0ba902b7'], $this->psr->records[0]['context']);
    }

    #[Test]
    public function theTraceFieldsStayOutWhenTheApplicationLoggerAddsItsOwn(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'paid', traceId: '4bf92f3577b34da6a3ce929d0e0e4736', spanId: '00f067aa0ba902b7');

        new ApplicationLogHandler(logger: $this->psr, includeTraceFields: false)->handle($entry);

        self::assertSame([], $this->psr->records[0]['context']);
    }

    #[Test]
    public function anEntryOutsideASpanCarriesNoTraceFields(): void
    {
        new ApplicationLogHandler($this->psr)->handle(new LogEntry(level: LogLevel::Info, message: 'boot', traceId: '4bf92f3577b34da6a3ce929d0e0e4736'));

        self::assertSame([], $this->psr->records[0]['context']);
    }
}
