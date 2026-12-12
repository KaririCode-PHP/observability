<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Drops every span: the kill switch when telemetry overhead is
 * unacceptable or a backend is overwhelmed.
 *
 * Spans still get valid ids (as NoopSpan), so propagation keeps working
 * and downstream services see the "not sampled" decision.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `new TracerOptions(sampler: new AlwaysOffSampler())`.
 *
 * References: OpenTelemetry trace SDK, built-in samplers.
 *
 * @api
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
