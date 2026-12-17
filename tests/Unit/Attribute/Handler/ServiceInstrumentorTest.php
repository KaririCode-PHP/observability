<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute\Handler;

use KaririCode\Observability\Attribute\Handler\ObservabilityProxy;
use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
use KaririCode\Observability\Attribute\InstrumentedCallable;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Tests\Fixture\Attribute\FailingService;
use KaririCode\Observability\Tests\Fixture\Attribute\StubService;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServiceInstrumentorTest extends TestCase
{
    private SpyExporter $exporter;
    private TracerImpl $tracer;
    private MetricRegistry $metrics;
    private NullHandler $logs;
    private ServiceInstrumentor $instrumentor;

    protected function setUp(): void
    {
        $this->exporter = new SpyExporter();
        $this->tracer = new TracerImpl(exporter: $this->exporter);
        $this->metrics = new MetricRegistry();
        $this->logs = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug);
        $logger->addHandler($this->logs);

        $this->instrumentor = new ServiceInstrumentor($this->tracer, $this->metrics, $logger);
    }

    // ── Scan ─────────────────────────────────────────────────────────────

    #[Test]
    public function scanFindsEveryAnnotatedInstanceMethod(): void
    {
        self::assertSame(
            ['processOrder', 'chargePayment', 'audit', 'cancelOrder', 'multiAnnotated'],
            array_keys($this->instrumentor->scan(StubService::class)),
        );
    }

    #[Test]
    public function scanExtractsTracedMetadata(): void
    {
        $metadata = $this->instrumentor->scan(StubService::class)['processOrder'];

        self::assertTrue($metadata->isTraced());
        self::assertFalse($metadata->isMetered());
        self::assertSame('order.process', $metadata->traced?->spanName);
        self::assertSame(SpanKind::Server, $metadata->traced->kind);
        self::assertSame(StubService::class . '::processOrder', $metadata->qualifiedName());
    }

    #[Test]
    public function observableExpandsIntoAllThreePillars(): void
    {
        $metadata = $this->instrumentor->scan(StubService::class)['cancelOrder'];

        self::assertTrue($metadata->isTraced() && $metadata->isMetered() && $metadata->isLogged());
        self::assertSame('cancellations', $metadata->metered?->metricName);
    }

    #[Test]
    public function unannotatedClassYieldsNothing(): void
    {
        self::assertSame([], $this->instrumentor->scan(\stdClass::class));
    }

    // ── Wrapping ─────────────────────────────────────────────────────────

    #[Test]
    public function plainMethodIsNotWrapped(): void
    {
        self::assertNull($this->instrumentor->wrapMethod(new StubService(), 'plainMethod'));
    }

    #[Test]
    public function wrappedMethodPreservesBehavior(): void
    {
        self::assertSame('processed:A-1', $this->wrap(new StubService(), 'processOrder')('A-1'));
    }

    #[Test]
    public function successfulCallExportsOneSpanWithUnsetStatus(): void
    {
        $this->wrap(new StubService(), 'processOrder')('A-1');
        $this->tracer->flush();

        $spans = $this->exportedSpans();
        self::assertCount(1, $spans);
        self::assertSame('order.process', $spans[0]->name);
        self::assertSame(SpanStatus::Unset, $spans[0]->status);
    }

    #[Test]
    public function failingCallRecordsErrorStatusAndErrorCounter(): void
    {
        $wrapped = $this->wrap(new FailingService(), 'fail');

        try {
            $wrapped();
            self::fail('The exception must propagate');
        } catch (\RuntimeException $exception) {
            self::assertSame('Boom', $exception->getMessage());
        }

        $this->tracer->flush();
        $spans = $this->exportedSpans();
        self::assertCount(1, $spans);
        self::assertSame(SpanStatus::Error, $spans[0]->status);
        self::assertSame('Boom', $spans[0]->statusDescription);
        self::assertContains('failing_errors_total', $this->counterNames());
    }

    #[Test]
    public function meteredCallCarriesItsStaticLabels(): void
    {
        $this->wrap(new StubService(), 'chargePayment')(99.9);

        $counters = array_values(array_filter(
            $this->metrics->collect()->counters,
            static fn(Counter $counter): bool => $counter->name === 'payments_total',
        ));
        self::assertCount(1, $counters);
        self::assertSame(['gateway' => 'stripe'], $counters[0]->labels);
        self::assertSame(1.0, $counters[0]->value());
    }

    #[Test]
    public function loggedCallEmitsEntryAndExitEntries(): void
    {
        $this->wrap(new StubService(), 'audit')('login');

        $messages = array_map(static fn(LogEntry $entry): string => $entry->message, $this->logs->captured());
        self::assertCount(2, $messages);
        self::assertStringContainsString('Entering', $messages[0]);
        self::assertStringContainsString('Exiting', $messages[1]);
    }

    #[Test]
    public function wrapAllCoversOnlyAnnotatedMethods(): void
    {
        self::assertSame(
            ['processOrder', 'chargePayment', 'audit', 'cancelOrder', 'multiAnnotated'],
            array_keys($this->instrumentor->wrapAll(new StubService())),
        );
    }

    // ── Proxy ────────────────────────────────────────────────────────────

    #[Test]
    public function serviceWithoutAnnotationsIsReturnedAsIs(): void
    {
        $plain = new \stdClass();

        self::assertSame($plain, $this->instrumentor->createProxy($plain));
    }

    #[Test]
    public function proxyInstrumentsAnnotatedCallsAndForwardsTheRest(): void
    {
        $service = new StubService();
        $proxy = $this->instrumentor->createProxy($service);
        if (!$proxy instanceof ObservabilityProxy) {
            self::fail('An annotated service must be proxied');
        }

        self::assertSame('processed:X-9', $proxy->__call('processOrder', ['X-9']));
        self::assertSame(42, $proxy->__call('plainMethod', []));
        self::assertSame($service, $proxy->unwrap());
    }

    private function wrap(object $service, string $method): InstrumentedCallable
    {
        return $this->instrumentor->wrapMethod($service, $method) ?? self::fail("{$method} is not instrumented");
    }

    /** @return list<SpanImpl> */
    private function exportedSpans(): array
    {
        $spans = [];
        foreach ($this->exporter->batches as $batch) {
            foreach ($batch as $item) {
                if ($item instanceof SpanImpl) {
                    $spans[] = $item;
                }
            }
        }

        return $spans;
    }

    /** @return list<string> */
    private function counterNames(): array
    {
        return array_values(array_map(
            static fn(Counter $counter): string => $counter->name,
            $this->metrics->collect()->counters,
        ));
    }
}
