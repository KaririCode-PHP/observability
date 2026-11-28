<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration\ProcessorPipeline;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * ProcessorPipeline-compatible processor that wraps data in a tracing span.
 *
 * Implements kariricode/contract's Processor interface, so it can be
 * registered directly in ProcessorRegistry for any context.
 *
 * ## Usage with ProcessorPipeline
 *
 * ```php
 * use KaririCode\ProcessorPipeline\ProcessorRegistry;
 *
 * $registry = new ProcessorRegistry();
 * $registry->register('observability', 'tracing', new TracingProcessor($tracer));
 *
 * // Any pipeline can add observability:
 * $pipeline = $builder->buildPipeline('observability', ['tracing']);
 * $result = $pipeline->process($input);
 * ```
 *
 * ## As a Decorator
 *
 * ```php
 * $tracedValidator = TracingProcessor::decorate($tracer, $emailValidator, 'validate.email');
 * $result = $tracedValidator->process($input);
 * ```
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

        return new class ($tracer, $processor, $name) implements Processor {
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

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
