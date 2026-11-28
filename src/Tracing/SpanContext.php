<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tracing;

use KaririCode\Observability\Exception\InvalidTraceContextException;

/**
 * Propagated identity of a span: trace-id, span-id, trace-flags and
 * tracestate, validated per W3C Trace Context Level 1 (lowercase hex,
 * all-zero ids are invalid).
 *
 * Value Object (Spec V4.3.3 E-008): immutable; withTraceState() returns a
 * new instance.
 */
final readonly class SpanContext
{
    private const string TRACE_ID_PATTERN = '/^[0-9a-f]{32}$/';
    private const string SPAN_ID_PATTERN = '/^[0-9a-f]{16}$/';
    private const string HEX_BYTE_PATTERN = '/^[0-9a-f]{2}$/';

    public function __construct(
        public string $traceId,
        public string $spanId,
        public ?string $parentSpanId = null,
        public int $traceFlags = 1,
        public string $traceState = '',
    ) {
        if (preg_match(self::TRACE_ID_PATTERN, $traceId) !== 1 || trim($traceId, '0') === '') {
            throw InvalidTraceContextException::invalidTraceId();
        }

        if (preg_match(self::SPAN_ID_PATTERN, $spanId) !== 1 || trim($spanId, '0') === '') {
            throw InvalidTraceContextException::invalidSpanId();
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
        return new self($this->traceId, $this->spanId, $this->parentSpanId, $this->traceFlags, $traceState);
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
        } catch (InvalidTraceContextException) {
            return null;
        }
    }
}
