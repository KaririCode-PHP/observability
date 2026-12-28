<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing\Propagator;

use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Core\Tracing\SpanContext;

/**
 * Zipkin B3 propagation: injects the single `b3` header, extracts both the
 * single-header and the multi-header (X-B3-*) forms.
 *
 * The sampling state is honoured on extract ("1" and "d" sampled, "0" not),
 * so a ParentBased sampler follows the upstream decision; 64-bit trace ids
 * are left-padded to 128 bits (openzipkin/b3-propagation).
 *
 * Preconditions: extract() receives untrusted headers and returns null for
 * a malformed trace or span id; a malformed parent id is left out.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; inject() returns a new carrier.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Propagator\B3Propagator;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 *
 * $b3 = new B3Propagator();
 * $context = new SpanContext(str_repeat('a', 32), str_repeat('b', 16));
 *
 * $headers = $b3->inject($context);
 *
 * assert($headers === ['b3' => str_repeat('a', 32) . '-' . str_repeat('b', 16) . '-1']);
 * assert($b3->extract($headers)?->isSampled() === true);
 * ```
 *
 * References: ADR-002; openzipkin/b3-propagation.
 *
 * @api
 */
final class B3Propagator implements Propagator
{
    private const string SPAN_ID = '/\A[0-9a-f]{16}\z/';

    #[\Override]
    public function inject(SpanContext $context, array $carrier = []): array
    {
        $sampled = $context->isSampled() ? '1' : '0';
        $header = "{$context->traceId}-{$context->spanId}-{$sampled}";

        if ($context->parentSpanId !== null) {
            $header .= "-{$context->parentSpanId}";
        }

        $carrier['b3'] = $header;

        return $carrier;
    }

    #[\Override]
    public function extract(array $carrier): ?SpanContext
    {
        $headers = array_change_key_case($carrier, CASE_LOWER);
        $single = self::header($headers, 'b3');

        return $single === null ? $this->fromMultipleHeaders($headers) : $this->fromSingleHeader($single);
    }

    private function fromSingleHeader(string $header): ?SpanContext
    {
        $parts = explode('-', $header);

        return count($parts) < 2 ? null : $this->context(traceId: $parts[0], spanId: $parts[1], sampled: $parts[2] ?? null, parentSpanId: $parts[3] ?? null);
    }

    /** @param array<array-key, mixed> $headers */
    private function fromMultipleHeaders(array $headers): ?SpanContext
    {
        $traceId = self::header($headers, 'x-b3-traceid');
        $spanId = self::header($headers, 'x-b3-spanid');
        if ($traceId === null || $spanId === null) {
            return null;
        }

        $sampled = self::header($headers, 'x-b3-flags') === '1' ? 'd' : self::header($headers, 'x-b3-sampled');

        return $this->context(traceId: $traceId, spanId: $spanId, sampled: $sampled, parentSpanId: self::header($headers, 'x-b3-parentspanid'));
    }

    /** @param array<array-key, mixed> $headers */
    private static function header(array $headers, string $name): ?string
    {
        $value = $headers[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    private function context(string $traceId, string $spanId, ?string $sampled, ?string $parentSpanId): ?SpanContext
    {
        if (strlen($traceId) === 16) {
            $traceId = str_repeat('0', 16) . $traceId;
        }

        try {
            return new SpanContext(
                traceId: $traceId,
                spanId: $spanId,
                parentSpanId: $parentSpanId !== null && preg_match(self::SPAN_ID, $parentSpanId) === 1 ? $parentSpanId : null,
                traceFlags: $sampled === '0' ? 0 : 1,
            );
        } catch (\Throwable) {
            return null;
        }
    }
}
