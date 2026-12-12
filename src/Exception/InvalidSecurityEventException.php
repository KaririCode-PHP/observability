<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A security event type outside the vocabulary's shape — a programming error
 * in the component that records it. Family Validation; code 8216 (ObCode).
 *
 * Preconditions: none; the rejected type is not repeated in the message.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `new SecurityEvent('Login Failed', LogLevel::Warning, '...')` throws invalidType().
 *
 * References: ADR-018, ADR-021; OWASP Logging Vocabulary Cheat Sheet.
 *
 * @api
 */
final class InvalidSecurityEventException extends ValidationException
{
    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidType(): self
    {
        return new self(
            ObCode::InvalidSecurityEventType,
            'Security event type is invalid: use a vocabulary name such as authn_login_fail ([a-z][a-z0-9_]{0,63}).',
        );
    }
}
