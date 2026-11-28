<?php

declare(strict_types=1);

namespace KaririCode\Observability\Security;

use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Exception\InvalidSecurityEventException;

/**
 * One security event named in the OWASP Application Logging Vocabulary: a type
 * such as `authn_login_fail`, the arguments the vocabulary lists for it, a
 * level and a fixed description.
 *
 * Arguments usually come from a request (user IDs, resource names), so each one
 * is cleaned: control characters, `,` and `:` become `_` and the value is cut
 * at 128 characters. That keeps `type:arg1,arg2` parseable and the line free
 * of injected text (ASVS 5.0 16.4.1). Descriptions are fixed text written by
 * the caller, never request data. List-valued vocabulary arguments, such as
 * the field list of `input_validation_fail`, are passed one argument per item.
 *
 * Preconditions: the type matches `[a-z][a-z0-9_]{0,63}`, else
 * InvalidSecurityEventException 8216.
 *
 * Example: `SecurityEvent::authnLoginFail($userId)` renders `authn_login_fail:joebob1`.
 *
 * References: OWASP Application Logging Vocabulary Cheat Sheet; ASVS 5.0 V16.3; ADR-018.
 */
final readonly class SecurityEvent
{
    private const string TYPE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    private const int MAX_ARGUMENT_LENGTH = 128;

    /** @var list<string> */
    public array $arguments;

    public function __construct(
        public string $type,
        public LogLevel $level,
        public string $description,
        string ...$arguments,
    ) {
        if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw InvalidSecurityEventException::invalidType();
        }

        $this->arguments = array_values(array_map(self::clean(...), $arguments));
    }

    public static function authnLoginSuccess(string $userId): self
    {
        return new self('authn_login_success', LogLevel::Info, 'User login succeeded', $userId);
    }

    public static function authnLoginFail(string $userId): self
    {
        return new self('authn_login_fail', LogLevel::Warning, 'User login failed', $userId);
    }

    public static function authnLoginLock(string $userId, string $reason): self
    {
        return new self('authn_login_lock', LogLevel::Warning, 'User login locked', $userId, $reason);
    }

    public static function authzFail(string $userId, string $resource): self
    {
        return new self('authz_fail', LogLevel::Critical, 'Access to a resource without entitlement was refused', $userId, $resource);
    }

    public static function excessRateLimitExceeded(string $userId, int $max): self
    {
        return new self('excess_rate_limit_exceeded', LogLevel::Warning, 'A rate limit was exceeded', $userId, (string) $max);
    }

    /** The vocabulary string SIEM rules key on: `type` or `type:arg1,arg2`. */
    public function vocabulary(): string
    {
        return $this->arguments === [] ? $this->type : $this->type . ':' . implode(',', $this->arguments);
    }

    private static function clean(string $argument): string
    {
        $safe = (string) preg_replace('/[\x00-\x1F\x7F:,]/u', '_', $argument);

        return mb_substr($safe, 0, self::MAX_ARGUMENT_LENGTH);
    }
}
