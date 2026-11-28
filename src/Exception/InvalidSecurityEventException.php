<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * A security event type outside the vocabulary's shape — a programming error
 * in the component that records it.
 *
 * Example: `new SecurityEvent('Login Failed', LogLevel::Warning, '...')` throws invalidType().
 */
final class InvalidSecurityEventException extends ObservabilityException implements Validation
{
    public static function invalidType(): self
    {
        return new self('Security event type is invalid: use a vocabulary name such as authn_login_fail ([a-z][a-z0-9_]{0,63}).', 8216);
    }
}
