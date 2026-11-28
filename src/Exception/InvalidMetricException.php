<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * A metric name or value that the data model rejects.
 *
 * Names may be built from runtime data, so the rejected name is not
 * repeated in the message (Spec V4.3.3 E-047).
 *
 * Example: `$registry->increment('http requests')` throws invalidName().
 */
final class InvalidMetricException extends ObservabilityException implements Validation
{
    public static function invalidName(): self
    {
        return new self('Metric name is invalid: it must match [a-zA-Z_:][a-zA-Z0-9_:.]*.', 8220);
    }

    public static function negativeIncrement(string $name): self
    {
        return new self("Counter '{$name}' received a negative increment; counters only grow.", 8221);
    }
}
