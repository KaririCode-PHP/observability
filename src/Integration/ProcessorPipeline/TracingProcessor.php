<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Processor-pipeline stage and decorator that wraps each processor call in
 * a span, so a pipeline shows up in the trace step by step.
 *
 * It implements kariricode/contract's Processor, so ProcessorRegistry takes
 * it like any other stage; decorate() wraps an existing processor instead.
 *
 * Preconditions: the span name is set per stage; without one, decorate()
 * derives it from the processor's class.
 *
 * Thread-safety: stateless; each call opens and ends its own span.
 *
 * Side effects: one span per call; the wrapped processor's exception is
 * recorded with Error status and rethrown.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Processor\Processor;
 * use KaririCode\Observability\Core\Exporter\JsonExporter;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Integration\ProcessorPipeline\TracingProcessor;
 *
 * $validate = new class implements Processor {
 *     public function process(mixed $input): mixed { return filter_var($input, FILTER_VALIDATE_EMAIL); }
 * };
 * $exporter = new JsonExporter('php://output');
 * $tracer = new Tracer($exporter);
 * $traced = TracingProcessor::decorate($tracer, $validate, 'validate.email');
 *
 * ob_start();
 * $result = $traced->process('ana@example.com');
 * $tracer->flush();
 *
 * assert($result === 'ana@example.com');
 * assert(str_contains((string) ob_get_clean(), '"name":"validate.email"'));
 * ```
 *
 * References: kariricode/contract Processor\Processor; ADR-007.
 *
 * @api
 */
final class TracingProcessor implements Processor
{
    public function __construct(
        private readonly Tracer $tracer,
        private readonly string $spanName = 'pipeline.process',
        private readonly SpanKind $spanKind = SpanKind::Internal,
    ) {}

    #[\Override]
    public function process(mixed $input): mixed
    {
        // Standalone marker: creates a span at this pipeline position and
        // passes input through unchanged. Use decorate() to wrap a real
        // processor whose execution can fail. A pass-through cannot throw,
        // so there is no catch here by design.
        $span = $this->tracer->startSpan($this->spanName, $this->spanKind);
        $span->setAttribute('processor.input_type', get_debug_type($input));

        try {

            return $input;
        } finally {
            $span->end();
        }
    }

    /**
     * Wraps another Processor with tracing.
     *
     * Returns a Processor-compatible closure that traces the delegate's execution.
     */
    public static function decorate(Tracer $tracer, Processor $processor, ?string $spanName = null): Processor
    {
        $name = $spanName ?? 'processor.' . self::shortName($processor);

        return new class (tracer: $tracer, delegate: $processor, spanName: $name) implements Processor {
            public function __construct(
                private readonly Tracer $tracer,
                private readonly Processor $delegate,
                private readonly string $spanName,
            ) {}

            #[\Override]
            public function process(mixed $input): mixed
            {
                $span = $this->tracer->startSpan($this->spanName, SpanKind::Internal);
                $span->setAttribute('processor.class', $this->delegate::class);
                $span->setAttribute('processor.input_type', get_debug_type($input));

                try {
                    $result = $this->delegate->process($input);
                    $span->setAttribute('processor.output_type', get_debug_type($result));

                    return $result;
                } catch (\Throwable $exception) {
                    $span->recordException($exception);
                    $span->setStatus(SpanStatus::Error, $exception->getMessage());

                    throw $exception;
                } finally {
                    $span->end();
                }
            }
        };
    }

    /**
     * snake_case short class name, valid as metric and span name. Anonymous
     * classes report "class@anonymous" plus a NUL byte and file path, which
     * MetricRegistry rejects, so they map to "anonymous".
     */
    private static function shortName(Processor $processor): string
    {
        $reflection = new \ReflectionClass($processor);
        $name = $reflection->isAnonymous() ? 'anonymous' : $reflection->getShortName();

        return strtolower((string) preg_replace(pattern: '/(?<!^)[A-Z]/', replacement: '_$0', subject: $name));
    }
}
