<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Integration\ProcessorPipeline\MetricsProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\ObservabilityProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\TracingProcessor;
use KaririCode\Observability\Tests\Fixture\Clock\SteppingClock;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixture\Pipeline\TrimWhitespace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Details the timing tests do not pin: exact durations of the pass-through
 * stages, names derived from the processor class, span attributes, and
 * decorators whose Telemetry leaves out a pillar.
 */
final class PipelineDecoratorDetailsTest extends TestCase
{
    #[Test]
    public function stagesMeasureExactlyOneClockStep(): void
    {
        $metrics = new MetricRegistry();
        $tracer = new TracerImpl(new SpyExporter());

        new MetricsProcessor($metrics, 'stage.metrics', new SteppingClock())->process('x');
        new ObservabilityProcessor($tracer, $metrics, 'stage.observed', new SteppingClock())->process('x');

        self::assertSame(
            ['stage.metrics_duration_ms' => 2.0, 'stage.metrics_total' => 1.0, 'stage.observed_duration_ms' => 2.0, 'stage.observed_total' => 1.0],
            $this->values($metrics),
        );
    }

    #[Test]
    public function decoratorsMeasureExactlyOneClockStepAndNameThemselvesAfterTheProcessor(): void
    {
        $metrics = new MetricRegistry();
        $exporter = new SpyExporter();
        $tracer = new TracerImpl($exporter);

        MetricsProcessor::decorate($metrics, new TrimWhitespace(), clock: new SteppingClock())->process(' a ');
        ObservabilityProcessor::decorate(new Telemetry($tracer, $metrics, clock: new SteppingClock()), new TrimWhitespace())->process(' b ');
        TracingProcessor::decorate($tracer, new TrimWhitespace())->process(' c ');
        $tracer->flush();

        self::assertSame(['processor.trim_whitespace_duration_ms' => 4.0, 'processor.trim_whitespace_total' => 2.0], $this->values($metrics));
        self::assertSame(['processor.trim_whitespace', 'processor.trim_whitespace'], array_map(static fn(SpanImpl $span): string => $span->name, $this->spans($exporter)));
    }

    #[Test]
    public function tracingDecoratorRecordsTypesAndTheFailure(): void
    {
        $exporter = new SpyExporter();
        $tracer = new TracerImpl($exporter);
        $failing = new class implements Processor {
            public function process(mixed $input): mixed
            {
                throw new \DomainException('rejected');
            }
        };

        new TracingProcessor($tracer, 'stage.traced')->process(42);
        TracingProcessor::decorate($tracer, new TrimWhitespace(), 'trim')->process(' x ');
        try {
            TracingProcessor::decorate($tracer, $failing, 'fail')->process([1]);
        } catch (\DomainException) {
        }
        $tracer->flush();

        [$stage, $trim, $fail] = $this->spans($exporter);
        self::assertSame('int', $stage->attributes['processor.input_type'] ?? null);
        self::assertSame([TrimWhitespace::class, 'string', 'string'], [
            $trim->attributes['processor.class'] ?? null,
            $trim->attributes['processor.input_type'] ?? null,
            $trim->attributes['processor.output_type'] ?? null,
        ]);
        self::assertSame(['exception'], array_map(static fn(array $event): string => $event['name'], $fail->events));
    }

    #[Test]
    public function observabilityDecoratorWorksWithoutATracerOrWithoutMetrics(): void
    {
        $metrics = new MetricRegistry();
        $failing = new class implements Processor {
            public function process(mixed $input): mixed
            {
                throw new \DomainException('rejected');
            }
        };

        self::assertSame('a', ObservabilityProcessor::decorate(new Telemetry(metrics: $metrics), new TrimWhitespace(), 'no_tracer')->process(' a '));
        self::assertSame('b', ObservabilityProcessor::decorate(new Telemetry(tracer: new TracerImpl()), new TrimWhitespace(), 'no_metrics')->process(' b '));
        foreach ([new Telemetry(metrics: $metrics), new Telemetry(tracer: new TracerImpl())] as $telemetry) {
            try {
                ObservabilityProcessor::decorate($telemetry, $failing, 'no_pillar_failure')->process('x');
                self::fail('The processor exception must propagate');
            } catch (\DomainException $exception) {
                self::assertSame('rejected', $exception->getMessage());
            }
        }

        self::assertSame(1.0, $this->values($metrics)['no_pillar_failure_errors_total'] ?? null);
    }

    /** @return array<string, float> counter values and histogram sums by name */
    private function values(MetricRegistry $metrics): array
    {
        $snapshot = $metrics->collect();
        $values = [];
        foreach ($snapshot->histograms as $histogram) {
            $values[$histogram->name] = ($values[$histogram->name] ?? 0.0) + $histogram->sum();
        }
        foreach ($snapshot->counters as $counter) {
            $values[$counter->name] = ($values[$counter->name] ?? 0.0) + $counter->value();
        }
        ksort($values);

        return $values;
    }

    /** @return list<SpanImpl> */
    private function spans(SpyExporter $exporter): array
    {
        return array_values(array_filter(array_merge(...$exporter->batches), static fn(mixed $item): bool => $item instanceof SpanImpl));
    }
}
