<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

/**
 * The three outcomes a sampler can return.
 *
 * Drop: the span is not recorded; the tracer returns a NoopSpan.
 * RecordOnly: the span is recorded locally (attributes, events, status) but
 * its sampled flag is cleared and it is never exported.
 * RecordAndSample: the span is recorded and exported to the backend.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Sampling\SamplingDecision;
 * use KaririCode\Observability\Core\Sampling\SamplingResult;
 *
 * $result = SamplingResult::recordOnly();
 *
 * assert($result->decision === SamplingDecision::RecordOnly);
 * assert($result->isRecording() && !$result->isSampled());
 * ```
 *
 * References: OpenTelemetry trace SDK, SamplingResult.
 *
 * @api
 */
enum SamplingDecision
{
    case Drop;
    case RecordOnly;
    case RecordAndSample;
}
