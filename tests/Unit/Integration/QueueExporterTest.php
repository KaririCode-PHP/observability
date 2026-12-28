<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Integration\QueueExporter;
use KaririCode\Observability\Integration\QueueWorker;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixture\Queue\InMemoryQueue;
use KaririCode\Observability\Tests\Fixture\Queue\WakingObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueueExporterTest extends TestCase
{
    private const string CHANNEL = 'observability.telemetry';

    #[Test]
    public function standaloneModeBuffersUntilFlush(): void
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

    #[Test]
    public function shutdownFlushesAndClosesTheDelegate(): void
    {
        $spy = new SpyExporter();
        $exporter = new QueueExporter($spy);

        $exporter->export(['item']);
        $exporter->shutdown();

        self::assertSame(1, $spy->exportedCount);
        self::assertSame(1, $spy->shutdownCalls);
    }

    #[Test]
    public function emptyExportIsANoOp(): void
    {
        $exporter = new QueueExporter(new SpyExporter());

        self::assertTrue($exporter->export([]));
        self::assertSame(0, $exporter->pendingCount);
    }

    #[Test]
    public function queueModeEnqueuesWithoutTouchingTheDelegate(): void
    {
        $queue = new InMemoryQueue();
        $spy = new SpyExporter();

        self::assertTrue(new QueueExporter($spy, $queue)->export([$this->finishedSpan()]));
        self::assertSame(1, $queue->size(self::CHANNEL));
        self::assertSame(0, $spy->exportCalls);
    }

    #[Test]
    public function workerRestoresSpansAndExportsThem(): void
    {
        $queue = new InMemoryQueue();
        new QueueExporter(new SpyExporter(), $queue)->export([$this->finishedSpan('checkout')]);

        $delegate = new SpyExporter();
        $this->runWorker($delegate, $queue, cycles: 2);

        self::assertSame(1, $delegate->exportedCount);
        $span = $delegate->batches[0][0] ?? null;
        if (!$span instanceof Span) {
            self::fail('The worker must restore Span instances');
        }
        self::assertSame('checkout', $span->name);
    }

    #[Group('fail-closed')]
    #[Test]
    public function payloadWithDisallowedClassesIsDropped(): void
    {
        $queue = new InMemoryQueue();
        $queue->push(self::CHANNEL, serialize([new \ArrayObject([1, 2])]));

        $delegate = new SpyExporter();
        $this->runWorker($delegate, $queue, cycles: 1);

        self::assertSame(0, $delegate->exportedCount);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theWorkerRunsNoCodeOfAClassOutsideTheAllowList(): void
    {
        $queue = new InMemoryQueue();
        $payload = serialize([$this->finishedSpan('kept'), new WakingObject(), [new WakingObject()]]);
        $queue->push(self::CHANNEL, $payload);
        $queue->push(self::CHANNEL, serialize(new WakingObject()));
        $queue->push(self::CHANNEL, substr($payload, 0, -5));

        WakingObject::$woken = 0;
        $delegate = new SpyExporter();
        $this->runWorker($delegate, $queue, cycles: 1);

        self::assertSame(0, WakingObject::$woken);
        self::assertCount(1, $delegate->batches);
        self::assertInstanceOf(Span::class, $delegate->batches[0][0] ?? null);
        self::assertStringNotContainsString(WakingObject::class . '::', var_export($delegate->batches[0][1] ?? null, true));
    }

    #[Test]
    public function failedEnqueueFallsBackToTheBuffer(): void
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

    private function finishedSpan(string $name = 'operation'): Span
    {
        $span = new Span(SpanContext::create(), $name, SpanKind::Internal);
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
