<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Delegates to different samplers based on the parent span's state.
 *
 * If the parent trace is sampled, this trace is also sampled (default).
 * If no parent exists, falls back to the root sampler.
 * Ensures consistent sampling decisions within a distributed trace.
 */
final class ParentBasedSampler implements Sampler
{
    public function __construct(
        private readonly Sampler $rootSampler,
        private readonly ?Sampler $remoteParentSampled = null,
        private readonly ?Sampler $remoteParentNotSampled = null,
    ) {}

    #[\Override]
    public function shouldSample(
        string $traceId,
        string $name,
        SpanKind $kind,
        ?SpanContext $parentContext = null,
    ): SamplingResult {
        if ($parentContext === null) {
            return $this->rootSampler->shouldSample($traceId, $name, $kind);
        }

        if ($parentContext->isSampled()) {
            $sampler = $this->remoteParentSampled ?? new AlwaysOnSampler();
            return $sampler->shouldSample($traceId, $name, $kind, $parentContext);
        }

        $sampler = $this->remoteParentNotSampled ?? new AlwaysOffSampler();
        return $sampler->shouldSample($traceId, $name, $kind, $parentContext);
    }

    #[\Override]
    public function description(): string
    {
        return "ParentBased({$this->rootSampler->description()})";
    }
}
