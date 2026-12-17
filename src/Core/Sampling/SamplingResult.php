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
 *     return new SamplingResult(SamplingDecision::RecordAndSample, ['sampler.rule' => 'checkout']);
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
