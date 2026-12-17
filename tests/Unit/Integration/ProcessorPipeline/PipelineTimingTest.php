<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Metrics\MetricSnapshot;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Integration\ProcessorPipeline\MetricsProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\ObservabilityProcessor;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pipeline decorators measured with a FrozenClock: names, counts and exact
 * durations (Spec V4.3.3 §19.2).
 */
final class PipelineTimingTest extends TestCase
{
    private FrozenClock $clock;

    private MetricRegistry $metrics;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock(startNanos: 0);
        $this->metrics = new MetricRegistry();
    }

    #[Test]
    public function metricsDecoratorRecordsCountAndExactDuration(): void
    {
        $decorated = MetricsProcessor::decorate($this->metrics, $this->taking(3_000_000), 'stage', $this->clock);

        self::assertSame('IN', $decorated->process('in'));
        self::assertSame(['stage_total' => 1.0], self::counters($this->metrics->collect()));
        self::assertSame(['stage_duration_ms' => 3.0], self::sums($this->metrics->collect()));
    }

    #[Test]
    public function metricsDecoratorCountsErrorsAndNamesAnonymousProcessors(): void
    {
        $decorated = MetricsProcessor::decorate($this->metrics, $this->failing(), clock: $this->clock);

        try {
            $decorated->process('x');
            self::fail('The exception must propagate');
        } catch (\UnexpectedValueException) {
        }

        self::assertSame(['processor.anonymous_errors_total' => 1.0, 'processor.anonymous_total' => 1.0], self::counters($this->metrics->collect()));
    }

    #[Test]
    public function metricsStageMeasuresItsOwnPosition(): void
    {
        self::assertSame('x', new MetricsProcessor($this->metrics, 'pipeline.validate', $this->clock)->process('x'));
        self::assertSame(['pipeline.validate_total' => 1.0], self::counters($this->metrics->collect()));
        self::assertSame(['pipeline.validate_duration_ms' => 0.0], self::sums($this->metrics->collect()));
    }

    #[Test]
    public function observabilityDecoratorRecordsSpanMetricsAndFailure(): void
    {
        $exporter = new SpyExporter();
        $tracer = new TracerImpl($exporter, new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()), clock: $this->clock);
        $telemetry = new Telemetry($tracer, $this->metrics, clock: $this->clock);

        self::assertSame('IN', ObservabilityProcessor::decorate($telemetry, $this->taking(2_000_000), 'sanitize')->process('in'));
        try {
            ObservabilityProcessor::decorate($telemetry, $this->failing(), 'sanitize')->process('in');
        } catch (\UnexpectedValueException) {
        }

        $ok = $exporter->batches[0][0] ?? null;
        $failed = $exporter->batches[1][0] ?? null;
        self::assertInstanceOf(SpanImpl::class, $ok);
        self::assertInstanceOf(SpanImpl::class, $failed);
        self::assertSame(['sanitize', SpanStatus::Unset], [$ok->name, $ok->status]);
        self::assertArrayHasKey('processor.class', $ok->attributes);
        self::assertSame([SpanStatus::Error, 'bad input', 1], [$failed->status, $failed->statusDescription, count($failed->events)]);
        self::assertSame(['sanitize_errors_total' => 1.0, 'sanitize_total' => 2.0], self::counters($this->metrics->collect()));
        self::assertSame(['sanitize_duration_ms' => 2.0], self::sums($this->metrics->collect()));
    }

    #[Test]
    public function observabilityStageRecordsTheInputType(): void
    {
        $exporter = new SpyExporter();
        $tracer = new TracerImpl($exporter, new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()), clock: $this->clock);

        self::assertSame(42, new ObservabilityProcessor($tracer, $this->metrics, 'pipeline.parse', $this->clock)->process(42));

        $span = $exporter->batches[0][0] ?? null;
        self::assertInstanceOf(SpanImpl::class, $span);
        self::assertSame(['pipeline.parse', 'int'], [$span->name, $span->attributes['processor.input_type'] ?? null]);
        self::assertSame(['pipeline.parse_duration_ms' => 0.0], self::sums($this->metrics->collect()));
    }

    private function taking(int $nanos): Processor
    {
        return new class ($this->clock, $nanos) implements Processor {
            public function __construct(private readonly FrozenClock $clock, private readonly int $nanos) {}

            public function process(mixed $input): mixed
            {
                $this->clock->advanceNanos($this->nanos);

                return strtoupper(is_scalar($input) ? (string) $input : '');
            }
        };
    }

    private function failing(): Processor
    {
        return new class implements Processor {
            public function process(mixed $input): mixed
            {
                throw new \UnexpectedValueException('bad input');
            }
        };
    }

    /** @return array<string, float> */
    private static function counters(MetricSnapshot $snapshot): array
    {
        $values = [];
        foreach ($snapshot->counters as $counter) {
            $values[$counter->name] = $counter->value();
        }
        ksort($values);

        return $values;
    }

    /** @return array<string, float> */
    private static function sums(MetricSnapshot $snapshot): array
    {
        $values = [];
        foreach ($snapshot->histograms as $histogram) {
            $values[$histogram->name] = $histogram->sum();
        }

        return $values;
    }
}
