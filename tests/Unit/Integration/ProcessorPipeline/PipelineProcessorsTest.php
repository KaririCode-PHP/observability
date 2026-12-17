<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Integration\ProcessorPipeline\MetricsProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\ObservabilityProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\TracingProcessor;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PipelineProcessorsTest extends TestCase
{
    private SpyExporter $exporter;
    private TracerImpl $tracer;
    private MetricRegistry $metrics;

    protected function setUp(): void
    {
        $this->exporter = new SpyExporter();
        $this->tracer = new TracerImpl(exporter: $this->exporter);
        $this->metrics = new MetricRegistry();
    }

    #[Test]
    public function tracingMarkerPassesInputThroughAndRecordsASpan(): void
    {
        self::assertSame(['k' => 'v'], new TracingProcessor($this->tracer, 'pipeline.stage')->process(['k' => 'v']));
        self::assertSame(['pipeline.stage'], array_map(static fn(SpanImpl $span): string => $span->name, $this->spans()));
    }

    #[Test]
    public function tracingDecoratorWrapsTheDelegate(): void
    {
        $decorated = TracingProcessor::decorate($this->tracer, $this->upper(), 'transform.upper');

        self::assertSame('HELLO', $decorated->process('hello'));
        self::assertSame('transform.upper', $this->spans()[0]->name);
    }

    #[Test]
    public function tracingDecoratorMarksFailedSpans(): void
    {
        try {
            TracingProcessor::decorate($this->tracer, $this->failing(), 'validate')->process('x');
            self::fail('The delegate exception must propagate');
        } catch (\DomainException) {
        }

        self::assertSame(SpanStatus::Error, $this->spans()[0]->status);
    }

    #[Test]
    public function metricsMarkerCountsAndTimes(): void
    {
        new MetricsProcessor($this->metrics, 'validate_email')->process('a@b.c');

        self::assertSame(['validate_email_total'], $this->counterNames());
        self::assertCount(1, $this->metrics->collect()->histograms);
    }

    #[Test]
    public function metricsDecoratorCountsErrors(): void
    {
        try {
            MetricsProcessor::decorate($this->metrics, $this->failing(), 'stage')->process('x');
        } catch (\DomainException) {
        }

        self::assertContains('stage_errors_total', $this->counterNames());
    }

    #[Test]
    public function observabilityDecoratorProducesSpanAndMetrics(): void
    {
        $decorated = ObservabilityProcessor::decorate(new Telemetry($this->tracer, $this->metrics), $this->trim(), 'sanitize_trim');

        self::assertSame('hi', $decorated->process('  hi  '));
        self::assertSame('sanitize_trim', $this->spans()[0]->name);
        self::assertContains('sanitize_trim_total', $this->counterNames());
    }

    #[Test]
    public function decoratorsCompose(): void
    {
        $value = '  hello world  ';

        foreach ([TracingProcessor::decorate($this->tracer, $this->trim()), MetricsProcessor::decorate($this->metrics, $this->upper())] as $stage) {
            $value = $stage->process($value);
        }

        self::assertSame('HELLO WORLD', $value);
    }

    private function upper(): Processor
    {
        return new class implements Processor {
            public function process(mixed $input): mixed
            {
                return strtoupper(is_string($input) ? $input : '');
            }
        };
    }

    private function trim(): Processor
    {
        return new class implements Processor {
            public function process(mixed $input): mixed
            {
                return trim(is_string($input) ? $input : '');
            }
        };
    }

    private function failing(): Processor
    {
        return new class implements Processor {
            public function process(mixed $input): mixed
            {
                throw new \DomainException('invalid input');
            }
        };
    }

    /** @return list<SpanImpl> */
    private function spans(): array
    {
        $this->tracer->flush();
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
