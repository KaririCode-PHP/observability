<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A span identifier that is not valid W3C Trace Context.
 *
 * The message never repeats the rejected value (Specification 4.8.1
 * E-047).
 * Family Validation; code 8201 (ObCode::InvalidSpanId).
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
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Exception\InvalidSpanIdException;
 * use KaririCode\Observability\Exception\ObCode;
 *
 * try {
 *     new SpanContext(str_repeat('a', 32), '0000000000000000');
 * } catch (InvalidSpanIdException $refused) {
 *     assert($refused->errorCode === ObCode::InvalidSpanId);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002, ADR-021, ADR-024; W3C Trace Context Level 1 §3.2.
 *
 * @api
 */
final class InvalidSpanIdException extends ValidationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::InvalidSpanId, message: $message);
    }

    public static function malformed(): self
    {
        return new self('Invalid span ID: expected 16 lowercase hex characters, not all zero.');
    }
}
