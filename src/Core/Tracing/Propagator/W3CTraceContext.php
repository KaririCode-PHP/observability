<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing\Propagator;

use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Core\Tracing\SpanContext;

/**
 * W3C Trace Context Level 1 propagation (traceparent + tracestate), the
 * default format (ADR-002).
 *
 * Header lookup is case-insensitive (HTTP field names are, RFC 9110 §5.1)
 * and also accepts PHP's $_SERVER form (HTTP_TRACEPARENT). tracestate is
 * propagated unchanged, as the specification requires of intermediaries.
 *
 * Preconditions: extract() receives untrusted headers; a malformed
 * traceparent yields null, never an exception, and a tracestate that is
 * not printable ASCII is left out.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; inject() returns a new carrier.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
 *
 * $parent = (new W3CTraceContext())->extract([
 *     'traceparent' => '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
 * ]);
 *
 * assert($parent?->traceId === '4bf92f3577b34da6a3ce929d0e0e4736');
 * assert($parent->spanId === '00f067aa0ba902b7' && $parent->isSampled());
 * ```
 *
 * References: ADR-002; W3C Trace Context Level 1; RFC 9110 §5.1.
 *
 * @api
 */
final class W3CTraceContext implements Propagator
{
    private const string TRACEPARENT = 'traceparent';
    private const string TRACESTATE = 'tracestate';

    /** Printable ASCII and tabs, all that a tracestate may hold (§3.3.1). */
    private const string HEADER_TEXT = '/\A[\x20-\x7E\t]+\z/';

    #[\Override]
    public function inject(SpanContext $context, array $carrier = []): array
    {
        $carrier[self::TRACEPARENT] = $context->toTraceparent();

        if ($context->traceState !== '') {
            $carrier[self::TRACESTATE] = $context->traceState;
        }

        return $carrier;
    }

    #[\Override]
    public function extract(array $carrier): ?SpanContext
    {
        $headers = array_change_key_case($carrier, CASE_LOWER);
        $traceparent = $headers[self::TRACEPARENT] ?? $headers['http_traceparent'] ?? null;

        if (!is_string($traceparent)) {
            return null;
        }

        $context = SpanContext::fromTraceparent($traceparent);
        $traceState = $headers[self::TRACESTATE] ?? $headers['http_tracestate'] ?? '';

        return $context !== null && preg_match(self::HEADER_TEXT, $traceState) === 1
            ? $context->withTraceState($traceState)
            : $context;
    }
}
