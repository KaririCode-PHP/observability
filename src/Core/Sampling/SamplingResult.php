<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

/**
 * A sampler's decision, with the attributes it adds to the span and the
 * tracestate it wants propagated.
 *
 * Preconditions: attribute values are scalars, as on any span.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Contract\Sampler;
 * use KaririCode\Observability\Core\Sampling\SamplingDecision;
 * use KaririCode\Observability\Core\Sampling\SamplingResult;
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $checkoutOnly = new class implements Sampler {
 *     public function shouldSample(
 *         string $traceId,
 *         string $name,
 *         SpanKind $kind,
 *         ?SpanContext $parentContext = null,
 *     ): SamplingResult {
 *         return $name === 'checkout'
 *             ? new SamplingResult(SamplingDecision::RecordAndSample, ['sampler.rule' => $name])
 *             : SamplingResult::drop();
 *     }
 *     public function description(): string { return 'CheckoutOnly'; }
 * };
 * $span = (new Tracer(options: new TracerOptions(sampler: $checkoutOnly)))->startSpan('checkout');
 *
 * assert($span instanceof Span && $span->attributes === ['sampler.rule' => 'checkout']);
 * ```
 *
 * References: OpenTelemetry trace SDK, SamplingResult.
 *
 * @api
 */
final readonly class SamplingResult
{
    /** @param array<string, string|int|float|bool> $attributes */
    public function __construct(
        public SamplingDecision $decision,
        public array $attributes = [],
        public string $traceState = '',
    ) {}

    public function isRecording(): bool
    {
        return $this->decision !== SamplingDecision::Drop;
    }

    public function isSampled(): bool
    {
        return $this->decision === SamplingDecision::RecordAndSample;
    }

    public static function drop(): self
    {
        return new self(SamplingDecision::Drop);
    }

    public static function recordOnly(): self
    {
        return new self(SamplingDecision::RecordOnly);
    }

    public static function recordAndSample(): self
    {
        return new self(SamplingDecision::RecordAndSample);
    }
}
