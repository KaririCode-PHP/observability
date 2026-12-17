<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Integration\QueueExporter;
use KaririCode\Observability\Integration\QueueWorker;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixture\Queue\InMemoryQueue;
use PHPUnit\Framework\TestCase;

final class QueueExporterTest extends TestCase
{
    private const string CHANNEL = 'observability.telemetry';

    public function testStandaloneModeBuffersUntilFlush(): void
    {
        $spy = new SpyExporter();
        $exporter = new QueueExporter($spy);

        self::assertTrue($exporter->export(['a', 'b']));
        self::assertSame(1, $exporter->pendingCount);
        self::assertSame(0, $spy->exportCalls);

        self::assertTrue($exporter->flush());
        self::assertSame(0, $exporter->pendingCount);
        self::assertSame([['a', 'b']], $spy->batches);
    }

    public function testShutdownFlushesAndClosesTheDelegate(): void
    {
        $spy = new SpyExporter();
        $exporter = new QueueExporter($spy);

        $exporter->export(['item']);
        $exporter->shutdown();

        self::assertSame(1, $spy->exportedCount);
        self::assertSame(1, $spy->shutdownCalls);
    }

    public function testEmptyExportIsANoOp(): void
    {
        $exporter = new QueueExporter(new SpyExporter());

        self::assertTrue($exporter->export([]));
        self::assertSame(0, $exporter->pendingCount);
    }

    public function testQueueModeEnqueuesWithoutTouchingTheDelegate(): void
    {
        $queue = new InMemoryQueue();
        $spy = new SpyExporter();

        self::assertTrue(new QueueExporter($spy, $queue)->export([$this->finishedSpan()]));
        self::assertSame(1, $queue->size(self::CHANNEL));
        self::assertSame(0, $spy->exportCalls);
    }

    public function testWorkerRestoresSpansAndExportsThem(): void
    {
        $queue = new InMemoryQueue();
        new QueueExporter(new SpyExporter(), $queue)->export([$this->finishedSpan('checkout')]);

        $delegate = new SpyExporter();
        $this->runWorker($delegate, $queue, cycles: 2);

        self::assertSame(1, $delegate->exportedCount);
        $span = $delegate->batches[0][0] ?? null;
        if (!$span instanceof SpanImpl) {
            self::fail('The worker must restore SpanImpl instances');
        }
        self::assertSame('checkout', $span->name);
    }

    public function testPayloadWithDisallowedClassesIsDropped(): void
    {
        $queue = new InMemoryQueue();
        $queue->push(self::CHANNEL, serialize([new \ArrayObject([1, 2])]));

        $delegate = new SpyExporter();
        $this->runWorker($delegate, $queue, cycles: 1);

        self::assertSame(0, $delegate->exportedCount);
    }

    public function testFailedEnqueueFallsBackToTheBuffer(): void
    {
        $queue = new class implements TelemetryQueue {
            public function push(string $channel, string $payload): void
            {
                throw new \RuntimeException('broker down');
            }

            public function pop(string $channel): ?string
            {
                return null;
            }
        };
        $exporter = new QueueExporter(new SpyExporter(), $queue);

        self::assertFalse($exporter->export(['a']));
        self::assertSame(1, $exporter->pendingCount);
    }

    private function finishedSpan(string $name = 'operation'): SpanImpl
    {
        $span = new SpanImpl(SpanContext::create(), $name, SpanKind::Internal);
        $span->end();

        return $span;
    }

    private function runWorker(SpyExporter $delegate, InMemoryQueue $queue, int $cycles): void
    {
        $completed = 0;
        new QueueWorker($delegate, $queue, sleep: static function (int $milliseconds): void {})->run(
            static function () use (&$completed, $cycles): bool {
                return $completed++ >= $cycles;
            },
        );
    }
}
