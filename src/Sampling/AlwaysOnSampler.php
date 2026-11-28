<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Records and exports every span. Suitable for development
 * and low-throughput staging environments.
 */
final class AlwaysOnSampler implements Sampler
{
    #[\Override]
    public function shouldSample(
        string $traceId,
        string $name,
        SpanKind $kind,
        ?SpanContext $parentContext = null,
    ): SamplingResult {
        return SamplingResult::recordAndSample();
    }

    #[\Override]
    public function description(): string
    {
        return 'AlwaysOnSampler';
    }
}
