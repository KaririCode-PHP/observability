<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;

/**
 * Records and exports every span: development, tests and low-traffic
 * environments.
 *
 * Preconditions: none; in production it exports every request's spans,
 * so size the backend accordingly.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `new TracerOptions(sampler: new AlwaysOnSampler())`.
 *
 * References: OpenTelemetry trace SDK, built-in samplers.
 *
 * @api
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
