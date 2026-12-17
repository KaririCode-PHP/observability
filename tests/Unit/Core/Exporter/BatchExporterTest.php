<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\BatchExporter;
use KaririCode\Observability\Core\Exporter\NullExporter;
use PHPUnit\Framework\TestCase;

final class BatchExporterTest extends TestCase
{
    public function testBuffersUntilThreshold(): void
    {
        $delegate = new NullExporter();
        $exporter = new BatchExporter($delegate, batchSize: 3);

        $exporter->export(['a']);
        $exporter->export(['b']);
        self::assertSame(0, $delegate->exportCount());

        $exporter->export(['c']);
        self::assertSame(1, $delegate->exportCount());
    }

    public function testFlushDrainsBuffer(): void
    {
        $delegate = new NullExporter();
        $exporter = new BatchExporter($delegate, batchSize: 100);

        $exporter->export(['a', 'b']);
        self::assertSame(0, $delegate->exportCount());

        $exporter->flush();
        self::assertSame(1, $delegate->exportCount());
    }

    public function testFlushOnEmptyBufferIsNoop(): void
    {
        $delegate = new NullExporter();
        $exporter = new BatchExporter($delegate);

        self::assertTrue($exporter->flush());
        self::assertSame(0, $delegate->exportCount());
    }

    public function testShutdownFlushesAndDelegates(): void
    {
        $delegate = new NullExporter();
        $exporter = new BatchExporter($delegate, batchSize: 100);

        $exporter->export(['a']);
        $exporter->shutdown();

        self::assertSame(1, $delegate->exportCount());
    }
}
