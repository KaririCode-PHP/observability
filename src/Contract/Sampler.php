<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Sampling\SamplingResult;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Decides whether a trace should be recorded and exported.
 *
 * Called by the Tracer before creating a span. If the result is Drop,
 * a NoopSpan is returned instead — zero overhead for unsampled traces.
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
