<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ContainerException;

/**
 * A container entry that observability reads is of another type.
 *
 * Family ContainerFailure; code 8242 (ObCode::UnexpectedServiceType).
 *
 * Preconditions: entryOfAnotherType() takes the entry's id and the type it
 * must have.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a container whose LoggerInterface entry is a string throws
 * entryOfAnotherType().
 *
 * References: ADR-011, ADR-021, ADR-023, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class UnexpectedServiceTypeException extends ContainerException
{
    /** The container entry that is missing or of another type. */
    public private(set) string $serviceId = '';
    /** The type the entry must have. */
    public private(set) string $expectedType = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::UnexpectedServiceType, message: $message);
    }

    public static function entryOfAnotherType(string $id, string $expected): self
    {
        $unexpected = new self('The container entry ' . self::quote($id) . ' is not a ' . self::quote($expected) . '.');
        $unexpected->serviceId = $id;
        $unexpected->expectedType = $expected;

        return $unexpected;
    }
}
