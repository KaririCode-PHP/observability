<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Drops every span. Kill switch for emergencies when telemetry
 * overhead is unacceptable or backends are overwhelmed.
 */
final class AlwaysOffSampler implements Sampler
{
    #[\Override]
    public function shouldSample(
        string $traceId,
        string $name,
        SpanKind $kind,
        ?SpanContext $parentContext = null,
    ): SamplingResult {
        return SamplingResult::drop();
    }

    #[\Override]
    public function description(): string
    {
        return 'AlwaysOffSampler';
    }
}
