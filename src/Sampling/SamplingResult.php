<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

/**
 * Carries the sampler's decision plus optional extra attributes
 * and trace state to propagate downstream.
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
