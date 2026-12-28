<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;

/**
 * Follows the parent's decision, so every span of a distributed trace is
 * kept or dropped together.
 *
 * A sampled parent delegates to remoteParentSampled (AlwaysOnSampler by
 * default), an unsampled one to remoteParentNotSampled (AlwaysOffSampler
 * by default); a span without a parent asks the root sampler.
 *
 * Preconditions: none; the parent context is the one the tracer resolved,
 * local or extracted from headers.
 *
 * Thread-safety: immutable; the delegates keep their own rules.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
 * use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $sampler = new ParentBasedSampler(new AlwaysOffSampler());
 * $sampledParent = SpanContext::create();
 *
 * $child = $sampler->shouldSample($sampledParent->traceId, 'job', SpanKind::Consumer, $sampledParent);
 * $root = $sampler->shouldSample(str_repeat('a', 32), 'job', SpanKind::Consumer);
 *
 * assert($child->isSampled() && !$root->isSampled());
 * ```
 *
 * References: ADR-002; OpenTelemetry trace SDK, ParentBased sampler.
 *
 * @api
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
            return $this->rootSampler->shouldSample(traceId: $traceId, name: $name, kind: $kind);
        }

        if ($parentContext->isSampled()) {
            $sampler = $this->remoteParentSampled ?? new AlwaysOnSampler();
            return $sampler->shouldSample(traceId: $traceId, name: $name, kind: $kind, parentContext: $parentContext);
        }

        $sampler = $this->remoteParentNotSampled ?? new AlwaysOffSampler();
        return $sampler->shouldSample(traceId: $traceId, name: $name, kind: $kind, parentContext: $parentContext);
    }

    #[\Override]
    public function description(): string
    {
        return "ParentBased({$this->rootSampler->description()})";
    }
}
