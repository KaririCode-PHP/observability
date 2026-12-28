<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;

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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $tracer = new Tracer(options: new TracerOptions(sampler: new AlwaysOffSampler()));
 *
 * $span = $tracer->startSpan('GET /orders');
 *
 * assert(!$span->isRecording() && !$span->spanContext->isSampled());
 * ```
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
