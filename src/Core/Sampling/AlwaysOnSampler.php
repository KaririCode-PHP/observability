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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $tracer = new Tracer(options: new TracerOptions(sampler: new AlwaysOnSampler()));
 *
 * $span = $tracer->startSpan('GET /orders');
 *
 * assert($span->isRecording() && $span->spanContext->isSampled());
 * ```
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
