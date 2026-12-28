<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Processor-pipeline stage and decorator recording a span and metrics per
 * processor call.
 *
 * As a stage it is a pass-through marker. decorate() wraps a real processor
 * in an INTERNAL span plus `{name}_total`, `{name}_errors_total` and
 * `{name}_duration_ms`. Its Telemetry may leave out the tracer or the
 * metrics; durations come from Telemetry's clock (Spec V4.3.3 §19.2).
 *
 * Preconditions: the operation name is a valid metric and span name;
 * without one, decorate() derives it from the processor's class.
 *
 * Thread-safety: stateless; each call opens and ends its own span.
 *
 * Side effects: one span and two or three metric writes per call; the
 * wrapped processor's exception is recorded on the span and rethrown.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Processor\Processor;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\Telemetry;
 * use KaririCode\Observability\Integration\ProcessorPipeline\ObservabilityProcessor;
 *
 * $trim = new class implements Processor {
 *     public function process(mixed $input): mixed { return trim($input); }
 * };
 * $metrics = new MetricRegistry();
 *
 * $observed = ObservabilityProcessor::decorate(new Telemetry(metrics: $metrics), $trim, 'sanitize');
 *
 * assert($observed->process('  Ana ') === 'Ana');
 * assert(isset($metrics->collect()->histograms['sanitize_duration_ms']));
 * ```
 *
 * References: kariricode/contract Processor\Processor; ADR-016.
 *
 * @api
 */
final class ObservabilityProcessor implements Processor
{
    public function __construct(
        private readonly Tracer $tracer,
        private readonly MetricCollector $metrics,
        private readonly string $operationName = 'pipeline.process',
        private readonly Clock $clock = new SystemClock(),
    ) {}

    #[\Override]
    public function process(mixed $input): mixed
    {
        $span = $this->tracer->startSpan($this->operationName, SpanKind::Internal);
        $span->setAttribute('processor.input_type', get_debug_type($input));
        $start = $this->clock->nanotime();
        $this->metrics->increment("{$this->operationName}_total");

        try {
            return $input;
        } finally {
            $this->metrics->histogram("{$this->operationName}_duration_ms", (float) ($this->clock->nanotime() - $start) / 1e6);
            $span->end();
        }
    }

    public static function decorate(Telemetry $telemetry, Processor $processor, ?string $operationName = null): Processor
    {
        $name = $operationName ?? 'processor.' . self::shortName($processor);

        return new class (telemetry: $telemetry, delegate: $processor, name: $name) implements Processor {
            public function __construct(
                private readonly Telemetry $telemetry,
                private readonly Processor $delegate,
                private readonly string $name,
            ) {}

            #[\Override]
            public function process(mixed $input): mixed
            {
                $span = $this->telemetry->tracer?->startSpan($this->name, SpanKind::Internal);
                $span?->setAttribute('processor.class', $this->delegate::class);
                $start = $this->telemetry->clock->nanotime();
                $this->telemetry->metrics?->increment("{$this->name}_total");

                try {
                    return $this->delegate->process($input);
                } catch (\Throwable $exception) {
                    $span?->recordException($exception);
                    $span?->setStatus(SpanStatus::Error, $exception->getMessage());
                    $this->telemetry->metrics?->increment("{$this->name}_errors_total");

                    throw $exception;
                } finally {
                    $elapsedMs = (float) ($this->telemetry->clock->nanotime() - $start) / 1e6;
                    $this->telemetry->metrics?->histogram("{$this->name}_duration_ms", $elapsedMs);
                    $span?->end();
                }
            }
        };
    }

    private static function shortName(Processor $processor): string
    {
        $reflection = new \ReflectionClass($processor);
        $name = $reflection->isAnonymous() ? 'anonymous' : $reflection->getShortName();

        return strtolower((string) preg_replace(pattern: '/(?<!^)[A-Z]/', replacement: '_$0', subject: $name));
    }
}
