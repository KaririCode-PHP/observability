<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

/**
 * Outcome of a sampling decision.
 *
 * Drop: span is not recorded and NoopSpan is returned.
 * RecordOnly: span is recorded locally but not exported.
 * RecordAndSample: span is recorded and exported to backend.
 */
enum SamplingDecision
{
    case Drop;
    case RecordOnly;
    case RecordAndSample;
}
