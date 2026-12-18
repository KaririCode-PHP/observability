<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ContainerException;

/**
 * The container returned no object for a service registered for
 * instrumentation.
 *
 * Family ContainerFailure; code 8241 (ObCode::ServiceTargetMissing).
 *
 * Preconditions: noObjectFor() takes the service's class name.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: an instrumented class the container cannot build throws
 * noObjectFor() on first resolution.
 *
 * References: ADR-008, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class ServiceTargetMissingException extends ContainerException
{
    /** The instrumented service the container returned no object for. */
    public private(set) string $serviceId = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ServiceTargetMissing, message: $message);
    }

    public static function noObjectFor(string $className): self
    {
        $missing = new self('The container returned no object for instrumented service ' . self::quote($className) . '.');
        $missing->serviceId = $className;

        return $missing;
    }
}
