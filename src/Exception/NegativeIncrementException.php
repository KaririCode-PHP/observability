<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A counter given a negative increment: counters only grow.
 *
 * Family Validation; code 8221 (ObCode::NegativeIncrement).
 *
 * Preconditions: onCounter() takes a name that already passed validation.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$registry->increment('jobs', -1.0)` throws onCounter('jobs').
 *
 * References: ADR-021, ADR-024; OpenMetrics 1.0 (counters).
 *
 * @api
 */
final class NegativeIncrementException extends ValidationException
{
    /** The counter given a negative increment. */
    public private(set) string $metric = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::NegativeIncrement, message: $message);
    }

    public static function onCounter(string $name): self
    {
        $negative = new self('Counter ' . self::quote($name) . ' received a negative increment; counters only grow.');
        $negative->metric = $name;

        return $negative;
    }
}
