<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Core\Tracing\SpanContext;

/**
 * Carries a trace context across a process boundary: writes it into the
 * headers of an outgoing call and reads it back from an incoming one.
 *
 * Implementations own one wire format: W3C Trace Context by default, B3
 * for Zipkin estates. The carrier is a header map; extract() reads header
 * names case-insensitively.
 *
 * Preconditions: the carrier maps header names to strings; extract() is
 * given untrusted input and returns null for anything malformed instead
 * of throwing.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; inject() returns a new carrier.
 *
 * Example:
 *
 *     $headers = $propagator->inject($span->spanContext, $headers);
 *     $parent  = $propagator->extract(['traceparent' => $request->getHeaderLine('traceparent')]);
 *
 * References: ADR-002; W3C Trace Context Level 1; B3 Propagation.
 *
 * @api
 */
interface Propagator
{
    /**
     * @param array<string, string> $carrier
     * @return array<string, string> Carrier with injected headers.
     */
    public function inject(SpanContext $context, array $carrier = []): array;

    /** @param array<string, string> $carrier */
    public function extract(array $carrier): ?SpanContext;
}
