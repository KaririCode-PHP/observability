<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * A trace or span identifier that is not valid W3C Trace Context.
 *
 * Identifiers often arrive in request headers, so the message never
 * repeats the rejected value: it would put attacker-controlled text into
 * logs (Spec V4.3.3 E-047).
 *
 * Example: `SpanContext::fromTraceparent()` returns null instead of
 * letting this escape; constructing a SpanContext directly throws it.
 */
final class InvalidTraceContextException extends ObservabilityException implements Validation
{
    public static function invalidTraceId(): self
    {
        return new self('Invalid trace ID: expected 32 lowercase hex characters, not all zero.', 8200);
    }

    public static function invalidSpanId(): self
    {
        return new self('Invalid span ID: expected 16 lowercase hex characters, not all zero.', 8201);
    }
}
