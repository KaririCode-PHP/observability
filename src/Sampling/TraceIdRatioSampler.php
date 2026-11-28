<?php

declare(strict_types=1);

namespace KaririCode\Observability\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Deterministic sampling based on trace ID hash.
 *
 * A ratio of 0.01 samples ~1% of traces. The decision is stable
 * for a given trace ID — all spans within a trace are either
 * sampled or dropped together, even across services.
 */
final class TraceIdRatioSampler implements Sampler
{
    private readonly float $upperBound;

    public function __construct(
        private readonly float $ratio,
    ) {
        if ($ratio < 0.0 || $ratio > 1.0) {
            throw ConfigurationException::invalidSamplingRatio();
        }

        // Pre-compute the threshold for the lower 8 bytes of the trace ID
        $this->upperBound = $ratio * (2 ** 63);
    }

    #[\Override]
    public function shouldSample(
        string $traceId,
        string $name,
        SpanKind $kind,
        ?SpanContext $parentContext = null,
    ): SamplingResult {
        if ($this->ratio >= 1.0) {
            return SamplingResult::recordAndSample();
        }

        if ($this->ratio <= 0.0) {
            return SamplingResult::drop();
        }

        // Use the lower 16 hex chars (8 bytes) of the trace ID
        // Lower 64 bits as a signed integer; |x| as in the Java SDK. PHP_INT_MIN
        // has no positive counterpart, so it maps to PHP_INT_MAX.
        $bytes = hex2bin(substr($traceId, 16, 16));
        $decoded = $bytes !== false && strlen($bytes) === 8 ? unpack('J', $bytes) : false;
        $value = is_array($decoded) && isset($decoded[1]) && is_int($decoded[1]) ? $decoded[1] : 0;
        $hash = $value === PHP_INT_MIN ? PHP_INT_MAX : abs($value);

        return $hash < $this->upperBound
            ? SamplingResult::recordAndSample()
            : SamplingResult::drop();
    }

    #[\Override]
    public function description(): string
    {
        return "TraceIdRatioSampler({$this->ratio})";
    }
}
