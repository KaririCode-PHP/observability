<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ContainerException;

/**
 * The container did not produce the service observability needs.
 * Family ContainerFailure; codes 8241–8242 (ObCode).
 *
 * Preconditions: factories take service ids and class names.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: an instrumented class registered for decoration that the
 * container cannot build raises targetMissing() on first resolution.
 *
 * References: ADR-008, ADR-021; Spec V4.3.3 §8.4.
 *
 * @api
 */
final class ServiceResolutionException extends ContainerException
{
    /** The container entry that is missing or of another type. */
    public private(set) string $serviceId = '';

    /** The type the entry must have. */
    public private(set) ?string $expectedType = null;

    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function targetMissing(string $className): self
    {
        $missing = new self(ObCode::ServiceTargetMissing, 'The container returned no object for instrumented service ' . self::quote($className) . '.');
        $missing->serviceId = $className;

        return $missing;
    }

    public static function unexpectedType(string $id, string $expected): self
    {
        $unexpected = new self(ObCode::UnexpectedServiceType, 'The container entry ' . self::quote($id) . ' is not a ' . self::quote($expected) . '.');
        $unexpected->serviceId = $id;
        $unexpected->expectedType = $expected;

        return $unexpected;
    }
}
