<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A trace identifier that is not valid W3C Trace Context.
 *
 * Identifiers often arrive in request headers, so the message never
 * repeats the rejected value: it would put attacker-controlled text into
 * logs (Specification 4.8.1 E-047).
 * Family Validation; code 8200 (ObCode::InvalidTraceId).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Exception\InvalidTraceIdException;
 * use KaririCode\Observability\Exception\ObCode;
 * use KaririCode\Observability\ValueObject\TraceId;
 *
 * try {
 *     new TraceId('xyz');
 * } catch (InvalidTraceIdException $refused) {
 *     assert($refused->errorCode === ObCode::InvalidTraceId);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002, ADR-021, ADR-024; W3C Trace Context Level 1 §3.2.
 *
 * @api
 */
final class InvalidTraceIdException extends ValidationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::InvalidTraceId, message: $message);
    }

    public static function malformed(): self
    {
        return new self('Invalid trace ID: expected 32 lowercase hex characters, not all zero.');
    }
}
