<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\SpanOptions;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Event\ExportCompletedEvent;
use KaririCode\Observability\Event\MetricRecordedEvent;
use KaririCode\Observability\Event\SpanEndedEvent;
use KaririCode\Observability\Event\SpanStartedEvent;
use KaririCode\Observability\Integration\ObservabilityEventPublisher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ObservabilityEventPublisherTest extends TestCase
{
    /** @var list<object> */
    private array $dispatched = [];
    private ObservabilityEventPublisher $publisher;

    protected function setUp(): void
    {
        $this->dispatched = [];
        $this->publisher = new ObservabilityEventPublisher(
            function (object $event): void {
                $this->dispatched[] = $event;
            }
        );
    }

    #[Test]
    public function onSpanStartedDispatchesEvent(): void
    {
        $this->publisher->onSpanStarted(new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), 'http.request', SpanKind::Server));

        $this->assertCount(1, $this->dispatched);
        $event = $this->dispatched[0];
        $this->assertInstanceOf(SpanStartedEvent::class, $event);
        $this->assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $event->traceId);
        $this->assertSame('00f067aa0ba902b7', $event->spanId);
        $this->assertSame('http.request', $event->name);
        $this->assertSame(SpanKind::Server, $event->kind);
    }

    #[Test]
    public function onSpanStartedWithParent(): void
    {
        $this->publisher->onSpanStarted(new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 'a0b1c2d3e4f50617'), 'child', SpanKind::Internal));

        $event = $this->dispatched[0];
        $this->assertInstanceOf(SpanStartedEvent::class, $event);
        $this->assertSame('a0b1c2d3e4f50617', $event->parentSpanId);
    }

    #[Test]
    public function onSpanEndedDispatchesEvent(): void
    {
        $clock = new FrozenClock(startNanos: 0);
        $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), 'db.query', SpanKind::Client, new SpanOptions(clock: $clock));
        $span->setAttribute('db.system', 'mysql');
        $span->setAttribute('db.operation', 'SELECT');
        $span->setAttribute('db.rows', 3);
        $span->addEvent('cache.miss');
        $span->setStatus(SpanStatus::Ok);
        $clock->advanceNanos(12_500_000);
        $span->end();

        $this->publisher->onSpanEnded($span);

        $this->assertCount(1, $this->dispatched);
        $event = $this->dispatched[0];
        $this->assertInstanceOf(SpanEndedEvent::class, $event);
        $this->assertSame(SpanStatus::Ok, $event->status);
        $this->assertSame(12.5, $event->durationMs);
        $this->assertSame(3, $event->attributeCount);
        $this->assertSame(1, $event->eventCount);
    }

    #[Test]
    public function onMetricRecordedDispatchesEvent(): void
    {
        $this->publisher->onMetricRecorded('http.requests', MetricType::Counter, 1.0, ['method' => 'GET']);

        $event = $this->dispatched[0];
        $this->assertInstanceOf(MetricRecordedEvent::class, $event);
        $this->assertSame('http.requests', $event->name);
        $this->assertSame(MetricType::Counter, $event->type);
        $this->assertSame(1.0, $event->value);
        $this->assertSame(['method' => 'GET'], $event->labels);
    }

    #[Test]
    public function onExportCompletedDispatchesEvent(): void
    {
        $this->publisher->onExportCompleted('OtlpJsonExporter', 42, true, 150.3);

        $event = $this->dispatched[0];
        $this->assertInstanceOf(ExportCompletedEvent::class, $event);
        $this->assertSame('OtlpJsonExporter', $event->exporterClass);
        $this->assertSame(42, $event->itemCount);
        $this->assertTrue($event->success);
        $this->assertSame(150.3, $event->durationMs);
    }

    #[Test]
    public function multipleEventsAccumulate(): void
    {
        $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), 'a', SpanKind::Internal);
        $this->publisher->onSpanStarted($span);
        $this->publisher->onMetricRecorded('m', MetricType::Gauge, 5.0);
        $span->end();
        $this->publisher->onSpanEnded($span);

        $this->assertCount(3, $this->dispatched);
        $this->assertInstanceOf(SpanStartedEvent::class, $this->dispatched[0]);
        $this->assertInstanceOf(MetricRecordedEvent::class, $this->dispatched[1]);
        $this->assertInstanceOf(SpanEndedEvent::class, $this->dispatched[2]);
    }
}
