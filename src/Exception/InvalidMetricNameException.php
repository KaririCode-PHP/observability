<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A metric name that the OpenMetrics grammar rejects.
 *
 * Names may be built from runtime data, so the rejected name is not
 * repeated in the message (Specification 4.8.1 E-047).
 * Family Validation; code 8220 (ObCode::InvalidMetricName).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$registry->increment('http requests')` throws malformed().
 *
 * References: ADR-021, ADR-024; OpenMetrics 1.0 (metric names).
 *
 * @api
 */
final class InvalidMetricNameException extends ValidationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::InvalidMetricName, message: $message);
    }

    public static function malformed(): self
    {
        return new self('Metric name is invalid: it must match [a-zA-Z_:][a-zA-Z0-9_:.]*.');
    }
}
