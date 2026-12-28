<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\SystemClock;

/**
 * Processor-pipeline stage and decorator recording invocations, errors and
 * duration of a stage.
 *
 * As a stage it is a pass-through marker; decorate() wraps a real
 * processor and records `{name}_total`, `{name}_errors_total` and
 * `{name}_duration_ms`. Durations come from the injected Clock (Spec V4.3.3
 * §19.2), so tests assert them exactly.
 *
 * Preconditions: the metric name is valid for the collector; without one,
 * decorate() derives `processor.{short class name}`.
 *
 * Thread-safety: stateless; the decorated processor keeps its own rules.
 *
 * Side effects: two or three metric writes per call; the wrapped
 * processor's exception is rethrown after it is counted.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Processor\Processor;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Integration\ProcessorPipeline\MetricsProcessor;
 *
 * $upper = new class implements Processor {
 *     public function process(mixed $input): mixed { return strtoupper($input); }
 * };
 * $metrics = new MetricRegistry();
 *
 * $metered = MetricsProcessor::decorate($metrics, $upper, 'normalize_sku');
 *
 * assert($metered->process('ab-1') === 'AB-1');
 * assert($metrics->collect()->counters['normalize_sku_total']->value() === 1.0);
 * ```
 *
 * References: kariricode/contract Processor\Processor; ADR-016.
 *
 * @api
 */
final class MetricsProcessor implements Processor
{
    public function __construct(
        private readonly MetricCollector $metrics,
        private readonly string $metricName = 'pipeline.process',
        private readonly Clock $clock = new SystemClock(),
    ) {}

    #[\Override]
    public function process(mixed $input): mixed
    {
        $start = $this->clock->nanotime();
        $this->metrics->increment("{$this->metricName}_total");

        try {
            return $input;
        } finally {
            $this->metrics->histogram("{$this->metricName}_duration_ms", (float) ($this->clock->nanotime() - $start) / 1e6);
        }
    }

    public static function decorate(
        MetricCollector $metrics,
        Processor $processor,
        ?string $metricName = null,
        Clock $clock = new SystemClock(),
    ): Processor {
        $name = $metricName ?? 'processor.' . self::shortName($processor);

        return new class (metrics: $metrics, delegate: $processor, metricName: $name, clock: $clock) implements Processor {
            public function __construct(
                private readonly MetricCollector $metrics,
                private readonly Processor $delegate,
                private readonly string $metricName,
                private readonly Clock $clock,
            ) {}

            #[\Override]
            public function process(mixed $input): mixed
            {
                $start = $this->clock->nanotime();
                $this->metrics->increment("{$this->metricName}_total");

                try {
                    return $this->delegate->process($input);
                } catch (\Throwable $exception) {
                    $this->metrics->increment("{$this->metricName}_errors_total");

                    throw $exception;
                } finally {
                    $this->metrics->histogram("{$this->metricName}_duration_ms", (float) ($this->clock->nanotime() - $start) / 1e6);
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
