<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Sampling\SamplingResult;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;

/**
 * Decides, before a span is created, whether its trace is recorded and
 * exported.
 *
 * The tracer asks the sampler first; a Drop decision yields a NoopSpan, so
 * an unsampled trace costs no attribute storage and no export. Composite
 * samplers (ParentBasedSampler) delegate by the parent's decision.
 *
 * Preconditions: the trace id is 32 lowercase hex characters; the decision
 * for one trace id is deterministic, so every service of a trace agrees.
 *
 * Thread-safety: stateless or read-only after construction.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
 * use KaririCode\Observability\Core\Sampling\SamplingDecision;
 * use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $sampler = new ParentBasedSampler(new TraceIdRatioSampler(1.0));
 *
 * $result = $sampler->shouldSample(str_repeat('a', 32), 'GET /orders', SpanKind::Server);
 *
 * assert($result->decision === SamplingDecision::RecordAndSample);
 * assert(str_starts_with($sampler->description(), 'ParentBased'));
 * ```
 *
 * References: ADR-002; OpenTelemetry trace SDK, sampling; SPEC-001 §5.
 *
 * @api
 */
interface Sampler
{
    public function shouldSample(
        string $traceId,
        string $name,
        SpanKind $kind,
        ?SpanContext $parentContext = null,
    ): SamplingResult;

    /** Human-readable description for debug/config output. */
    public function description(): string;
}
