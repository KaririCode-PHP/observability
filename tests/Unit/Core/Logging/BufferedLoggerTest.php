<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\BufferedLogger;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Enum\LogLevel;
use PHPUnit\Framework\TestCase;

final class BufferedLoggerTest extends TestCase
{
    public function testBufferedLoggerDelegatesToInnerLogger(): void
    {
        $handler = new NullHandler(capture: true);
        $inner = new StructuredLogger(LogLevel::Debug);
        $inner->addHandler($handler);

        $buffered = new BufferedLogger($inner);
        $buffered->info('test message');

        // Delegate receives every message immediately
        $this->assertCount(1, $handler->captured());
        $this->assertSame('test message', $handler->captured()[0]->message);
    }

    public function testBufferedLoggerFlushesOnThreshold(): void
    {
        $exporter = new NullExporter();
        $inner = new StructuredLogger(LogLevel::Debug);
        $buffered = new BufferedLogger($inner, $exporter, batchSize: 3);

        $buffered->debug('a');
        $buffered->debug('b');
        $this->assertSame(0, $exporter->exportCount());

        $buffered->debug('c'); // 3rd entry → flush
        $this->assertSame(1, $exporter->exportCount());
    }

    public function testBufferedLoggerFlushesOnCritical(): void
    {
        $exporter = new NullExporter();
        $inner = new StructuredLogger(LogLevel::Debug);
        $buffered = new BufferedLogger($inner, $exporter, batchSize: 100);

        $buffered->debug('a');
        $buffered->critical('panic'); // Forces immediate flush

        $this->assertSame(1, $exporter->exportCount());
    }

    public function testBufferedLoggerManualFlush(): void
    {
        $exporter = new NullExporter();
        $inner = new StructuredLogger(LogLevel::Debug);
        $buffered = new BufferedLogger($inner, $exporter, batchSize: 100);

        $buffered->info('one');
        $buffered->info('two');
        $buffered->flush();

        $this->assertSame(1, $exporter->exportCount());
    }

    public function testBufferedLoggerAllLevelMethods(): void
    {
        $handler = new NullHandler(capture: true);
        $inner = new StructuredLogger(LogLevel::Debug);
        $inner->addHandler($handler);

        $buffered = new BufferedLogger($inner);

        $buffered->emergency('e');
        $buffered->alert('a');
        $buffered->critical('c');
        $buffered->error('r');
        $buffered->warning('w');
        $buffered->notice('n');
        $buffered->info('i');
        $buffered->debug('d');

        $this->assertCount(8, $handler->captured());
    }
}
