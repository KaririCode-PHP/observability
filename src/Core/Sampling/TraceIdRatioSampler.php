<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Sampling;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Exception\InvalidSamplingRatioException;

/**
 * Samples a fixed share of traces, decided from the trace id alone.
 *
 * The lower 8 bytes of the trace id, read as a signed 64-bit integer and
 * taken in absolute value as the Java SDK does, are compared with
 * ratio × 2^63. The decision is stable for a trace id, so every service
 * that uses the same ratio keeps or drops the same traces.
 *
 * Preconditions: 0.0 ≤ ratio ≤ 1.0, else InvalidSamplingRatioException; trace
 * ids come from a random source (IdGenerator), as W3C Trace Context
 * requires.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $sampler = new TraceIdRatioSampler(0.5);
 * $traceId = str_repeat('0', 31) . '1';
 *
 * $first = $sampler->shouldSample($traceId, 'GET /orders', SpanKind::Server);
 * $again = $sampler->shouldSample($traceId, 'db.query', SpanKind::Client);
 *
 * assert($first->decision === $again->decision);   // every service decides alike
 * assert((new TraceIdRatioSampler(0.0))->shouldSample($traceId, 'x', SpanKind::Server)->isSampled()
 *     === false);
 * ```
 *
 * References: OpenTelemetry trace SDK, TraceIdRatioBased sampler.
 *
 * @api
 */
final class TraceIdRatioSampler implements Sampler
{
    private readonly float $upperBound;

    public function __construct(
        private readonly float $ratio,
    ) {
        if ($ratio < 0.0 || $ratio > 1.0) {
            throw InvalidSamplingRatioException::outsideUnitInterval();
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
        $bytes = hex2bin(substr(string: $traceId, offset: 16, length: 16));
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
