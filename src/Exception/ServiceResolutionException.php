<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\ContainerFailure;

/**
 * The container did not produce the service observability needs.
 *
 * Example: an instrumented class registered for decoration that the
 * container cannot build raises targetMissing() on first resolution.
 */
final class ServiceResolutionException extends ObservabilityException implements ContainerFailure
{
    public static function targetMissing(string $className): self
    {
        return new self("The container returned no object for instrumented service {$className}.", 8241);
    }

    public static function unexpectedType(string $id, string $expected): self
    {
        return new self("The container entry {$id} is not a {$expected}.", 8242);
    }
}
