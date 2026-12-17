<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A metric name or value that the data model rejects.
 *
 * Names may be built from runtime data, so the rejected name is not
 * repeated in the message (Spec V4.3.3 E-047). Family Validation; codes
 * 8220–8221 (ObCode).
 *
 * Preconditions: negativeIncrement() takes a name that already passed
 * validation.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$registry->increment('http requests')` throws invalidName().
 *
 * References: ADR-021; OpenMetrics 1.0 (metric names); Spec V4.3.3
 * E-047.
 *
 * @api
 */
final class InvalidMetricException extends ValidationException
{
    /** The counter given a negative increment. */
    public private(set) ?string $metric = null;

    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidName(): self
    {
        return new self(ObCode::InvalidMetricName, 'Metric name is invalid: it must match [a-zA-Z_:][a-zA-Z0-9_:.]*.');
    }

    public static function negativeIncrement(string $name): self
    {
        $negative = new self(ObCode::NegativeIncrement, 'Counter ' . self::quote($name) . ' received a negative increment; counters only grow.');
        $negative->metric = $name;

        return $negative;
    }
}
