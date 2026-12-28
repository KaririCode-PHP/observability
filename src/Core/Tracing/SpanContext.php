<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Exception\InvalidSpanIdException;
use KaririCode\Observability\Exception\InvalidTraceIdException;

/**
 * Propagated identity of a span: trace-id, span-id, trace-flags and
 * tracestate, validated per W3C Trace Context Level 1 (lowercase hex,
 * all-zero ids are invalid).
 *
 * Value Object (Spec V4.3.3 E-008): immutable; withTraceState() returns a
 * new instance.
 *
 * Preconditions: the trace id is 32 and the span id 16 lowercase hex
 * characters, not all zero; otherwise the constructor throws
 * InvalidTraceIdException or InvalidSpanIdException. fromTraceparent()
 * returns null instead.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 *
 * $context = SpanContext::fromTraceparent(
 *     '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
 * );
 *
 * assert($context?->isSampled() === true);
 * assert($context->toTraceparent() === '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');
 * assert(SpanContext::fromTraceparent('not-a-traceparent') === null);
 * ```
 *
 * References: ADR-002, ADR-011; W3C Trace Context Level 1 §3.2.
 *
 * @api
 */
final readonly class SpanContext
{
    private const string TRACE_ID_PATTERN = '/^[0-9a-f]{32}\z/';
    private const string SPAN_ID_PATTERN = '/^[0-9a-f]{16}\z/';
    private const string HEX_BYTE_PATTERN = '/^[0-9a-f]{2}\z/';

    public function __construct(
        public string $traceId,
        public string $spanId,
        public ?string $parentSpanId = null,
        public int $traceFlags = 1,
        public string $traceState = '',
    ) {
        if (preg_match(self::TRACE_ID_PATTERN, $traceId) !== 1 || trim($traceId, '0') === '') {
            throw InvalidTraceIdException::malformed();
        }

        if (preg_match(self::SPAN_ID_PATTERN, $spanId) !== 1 || trim($spanId, '0') === '') {
            throw InvalidSpanIdException::malformed();
        }
    }

    public static function create(?string $parentTraceId = null, ?string $parentSpanId = null, ?IdGenerator $ids = null): self
    {
        $ids ??= new IdGenerator();

        return new self(
            traceId: $parentTraceId ?? $ids->traceId(),
            spanId: $ids->spanId(),
            parentSpanId: $parentSpanId,
        );
    }

    public function isSampled(): bool
    {
        return ($this->traceFlags & 0x01) !== 0;
    }

    public function withTraceState(string $traceState): self
    {
        return new self(traceId: $this->traceId, spanId: $this->spanId, parentSpanId: $this->parentSpanId, traceFlags: $this->traceFlags, traceState: $traceState);
    }

    public function toTraceparent(): string
    {
        return sprintf('00-%s-%s-%02x', $this->traceId, $this->spanId, $this->traceFlags & 0xff);
    }

    /**
     * Parses a traceparent header; null when it is invalid, which W3C
     * requires callers to treat as "no parent" (start a new trace).
     * Higher versions are parsed by their first four fields (§3.2.4).
     */
    public static function fromTraceparent(string $header): ?self
    {
        $parts = explode('-', trim($header));

        if (count($parts) < 4) {
            return null;
        }

        [$version, $traceId, $spanId, $flags] = $parts;

        $validVersion = preg_match(self::HEX_BYTE_PATTERN, $version) === 1 && $version !== 'ff';

        if (!$validVersion || ($version === '00' && count($parts) !== 4)) {
            return null;
        }

        if (preg_match(self::HEX_BYTE_PATTERN, $flags) !== 1) {
            return null;
        }

        try {
            return new self(traceId: $traceId, spanId: $spanId, traceFlags: (int) hexdec($flags));
        } catch (InvalidTraceIdException|InvalidSpanIdException) {
            return null;
        }
    }
}
