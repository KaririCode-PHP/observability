<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core;

use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricSnapshot;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\NoopSpan;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A failing metric store or tracer never reaches the application. */
final class ObservabilityFacadeFailureTest extends TestCase
{
    #[Test]
    public function aFailingMetricStoreIsAskedAndDoesNotStopTheApplication(): void
    {
        $metrics = new class implements MetricCollector {
            /** @var list<string> */
            public array $asked = [];

            public function increment(string $name, float $value = 1.0, array $labels = []): void
            {
                $this->fail($name);
            }

            public function gauge(string $name, float $value, array $labels = []): void
            {
                $this->fail($name);
            }

            public function histogram(string $name, float $value, array $labels = []): void
            {
                $this->fail($name);
            }

            public function summary(string $name, float $value, array $labels = []): void
            {
                $this->fail($name);
            }

            public function collect(): MetricSnapshot
            {
                return new MetricSnapshot([], [], []);
            }

            public function reset(): void {}

            private function fail(string $name): never
            {
                $this->asked[] = $name;

                throw new \RuntimeException('the store is gone');
            }
        };
        $facade = new ObservabilityFacade(new StructuredLogger(), $metrics, self::failingTracer());

        $facade->increment('requests');
        $facade->gauge('memory', 1.0);
        $facade->histogram('latency', 2.0);

        self::assertSame(['requests', 'memory', 'latency'], $metrics->asked);
    }

    #[Test]
    public function aTracerThatCannotFlushDoesNotStopTheShutdown(): void
    {
        $tracer = self::failingTracer();
        $facade = new ObservabilityFacade(new StructuredLogger(), self::createStub(MetricCollector::class), $tracer);

        $facade->flush();
        $facade->shutdown();

        self::assertSame(2, $tracer->flushed);
    }

    /** @return Tracer&object{flushed: int} */
    private static function failingTracer(): Tracer
    {
        return new class implements Tracer {
            public int $flushed = 0;

            public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, Span|SpanContext|null $parent = null): Span
            {
                return new NoopSpan(SpanContext::create(), $name, $kind);
            }

            public function activeSpan(): ?Span
            {
                return null;
            }

            public function flush(): void
            {
                ++$this->flushed;

                throw new \RuntimeException('the collector is gone');
            }
        };
    }
}
