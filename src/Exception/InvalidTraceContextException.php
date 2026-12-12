<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A trace or span identifier that is not valid W3C Trace Context.
 *
 * Identifiers often arrive in request headers, so the message never
 * repeats the rejected value: it would put attacker-controlled text into
 * logs (Spec V4.3.3 E-047). Family Validation; codes 8200–8201 (ObCode).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `SpanContext::fromTraceparent()` returns null instead of
 * letting this escape; constructing a SpanContext directly throws it.
 *
 * References: ADR-002, ADR-021; W3C Trace Context Level 1 §3.2.
 *
 * @api
 */
final class InvalidTraceContextException extends ValidationException
{
    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidTraceId(): self
    {
        return new self(ObCode::InvalidTraceId, 'Invalid trace ID: expected 32 lowercase hex characters, not all zero.');
    }

    public static function invalidSpanId(): self
    {
        return new self(ObCode::InvalidSpanId, 'Invalid span ID: expected 16 lowercase hex characters, not all zero.');
    }
}
