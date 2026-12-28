<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Security;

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
 * Named arguments document what each one is (`userId: $id`); only their
 * order reaches the vocabulary string.
 *
 * Preconditions: the type matches `[a-z][a-z0-9_]{0,63}`, else
 * InvalidSecurityEventException 8216.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Security\SecurityEvent;
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * $event = SecurityEvent::authzFail('joebob1', 'orders/42');
 *
 * assert($event->vocabulary() === 'authz_fail:joebob1,orders/42');
 * assert($event->level === LogLevel::Critical);
 * ```
 *
 * References: OWASP Application Logging Vocabulary Cheat Sheet; ASVS 5.0 V16.3; ADR-018.
 *
 * @api
 */
final readonly class SecurityEvent
{
    private const string TYPE_PATTERN = '/^[a-z][a-z0-9_]{0,63}\z/';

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
        return new self(type: 'authn_login_success', level: LogLevel::Info, description: 'User login succeeded', userId: $userId);
    }

    public static function authnLoginFail(string $userId): self
    {
        return new self(type: 'authn_login_fail', level: LogLevel::Warning, description: 'User login failed', userId: $userId);
    }

    public static function authnLoginLock(string $userId, string $reason): self
    {
        return new self(type: 'authn_login_lock', level: LogLevel::Warning, description: 'User login locked', userId: $userId, reason: $reason);
    }

    public static function authzFail(string $userId, string $resource): self
    {
        return new self(type: 'authz_fail', level: LogLevel::Critical, description: 'Access to a resource without entitlement was refused', userId: $userId, resource: $resource);
    }

    public static function excessRateLimitExceeded(string $userId, int $max): self
    {
        return new self(type: 'excess_rate_limit_exceeded', level: LogLevel::Warning, description: 'A rate limit was exceeded', userId: $userId, max: (string) $max);
    }

    /** The vocabulary string SIEM rules key on: `type` or `type:arg1,arg2`. */
    public function vocabulary(): string
    {
        return $this->arguments === [] ? $this->type : $this->type . ':' . implode(',', $this->arguments);
    }

    private static function clean(string $argument): string
    {
        $safe = (string) preg_replace(pattern: '/[\x00-\x1F\x7F:,]/u', replacement: '_', subject: $argument);

        return mb_substr(string: $safe, start: 0, length: self::MAX_ARGUMENT_LENGTH);
    }
}
