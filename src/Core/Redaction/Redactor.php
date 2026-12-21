<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Redaction;

/**
 * Masks secrets and personal data before telemetry leaves the process: the
 * one rule for log entries (RedactionProcessor) and spans (Span).
 *
 * It masks a value whole when its name announces a secret, whatever the
 * value looks like: `password`, `X-Api-Key`, `db.connection.password`,
 * `http.request.header.authorization`. A name matches by its ending, without
 * case and without separators; `auth`, `pin` and `rg` match whole. Text
 * under any other name is searched for email addresses, CPF and CNPJ
 * numbers, card numbers, credentials in URLs and headers, private keys and
 * `password=…` assignments. The public properties of a plain object follow
 * the rule of names; an object with nothing to mask passes unchanged.
 *
 * Preconditions: extra patterns are valid PCRE: a pattern that errors
 * (preg_replace() returns null) leaves the text as it was, silently.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads the public properties of plain objects.
 *
 * Example: `new Redactor()->value('user_password', 'hunter2')` is
 * `[SECRET_REDACTED]`.
 *
 * References: ADR-025; Specification §20.3, §23.7; OWASP Logging Cheat
 * Sheet (data to exclude); CWE-532; LGPD art. 46.
 *
 * @internal
 */
final readonly class Redactor
{
    private const string SECRET = '[SECRET_REDACTED]';

    private const string TOO_DEEP = '[DEPTH_LIMIT]';

    /** Deeper values are replaced whole, which also stops reference cycles. */
    private const int MAX_DEPTH = 32;

    private const string SENSITIVE_NAME = '/(?:password|passwd|pwd|passphrase|secret|token|api[^a-z0-9]*key|authorization|cookie'
        . '|session[^a-z0-9]*id|private[^a-z0-9]*key|credentials?|credit[^a-z0-9]*card|card[^a-z0-9]*number|cvv|ssn|cpf|cnpj)[^a-z0-9]*\z'
        . '|\A[^a-z0-9]*(?:auth|pin|rg)[^a-z0-9]*\z/i';

    /** A name that holds a password, or `token` where it is a key and not prose, up to its value. */
    private const string ASSIGNMENT = '(?:(?:password|passwd|pwd|passphrase)["\']?\s*+[:=]|token(?:["\']\s*+:|\s*+=))\s*+';

    /** The order matters: a password in a URL goes before the email address its host would complete. */
    private const array PATTERNS = [
        '~(://[^\s/:@]*):[^\s/@]+@~' => '$1:' . self::SECRET . '@',
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|\z)/s' => '[PRIVATE_KEY_REDACTED]',
        '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/' => '[EMAIL_REDACTED]',
        '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/'                     => '[CPF_REDACTED]',
        '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/'             => '[CNPJ_REDACTED]',
        '/\b\d{4}[\s-]?\d{4}[\s-]?\d{4}[\s-]?\d{4}\b/'           => '[CARD_REDACTED]',
        '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i'                      => 'Bearer [TOKEN_REDACTED]',
        '/((?:authorization|cookie)["\']?\s*+[:=]\s*+["\']?+)(?!Bearer\s)[^\r\n"\']+/i' => '$1' . self::SECRET,
        '/(?:api[_-]?key|apikey|secret)["\']?\s*[:=]\s*["\']?[A-Za-z0-9\-._]{8,}/i' => '[API_KEY_REDACTED]',
        '/(' . self::ASSIGNMENT . ')(["\'])(?:\\\\.|(?!\2)[^\\\\])*+/is' => '$1$2' . self::SECRET,
        '/(' . self::ASSIGNMENT . ')(?!["\'])[^\s"\'&,;]+/i' => '$1' . self::SECRET,
    ];

    /** @var array<non-empty-string, string> pattern → replacement */
    private array $patterns;

    /** @param array<non-empty-string, string> $extraPatterns pattern → replacement, applied after the built-in ones */
    public function __construct(array $extraPatterns = [])
    {
        $this->patterns = $extraPatterns === [] ? self::PATTERNS : [...self::PATTERNS, ...$extraPatterns];
    }

    public function text(string $text): string
    {
        foreach ($this->patterns as $pattern => $replacement) {
            $text = preg_replace(pattern: $pattern, replacement: $replacement, subject: $text) ?? $text;
        }

        return $text;
    }

    /** The scalar of a span attribute, masked by its name or by what it holds. */
    public function attribute(string $name, string|int|float|bool $value): string|int|float|bool
    {
        if (self::isSensitive($name)) {
            return self::SECRET;
        }

        return is_string($value) ? $this->text($value) : $value;
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $fields
     * @return array<TKey, mixed>
     */
    public function fields(array $fields, int $depth = 0): array
    {
        $redacted = [];

        foreach ($fields as $name => $value) {
            $redacted[$name] = self::isSensitive((string) $name) ? self::SECRET : $this->value($value, $depth);
        }

        return $redacted;
    }

    private function value(mixed $value, int $depth): mixed
    {
        return match (true) {
            is_string($value) => $this->text($value),
            !is_array($value) && !is_object($value) => $value,
            $depth >= self::MAX_DEPTH => self::TOO_DEEP,
            is_array($value) => $this->fields($value, $depth + 1),
            default => $this->object($value, $depth),
        };
    }

    /** @return object|array<array-key, mixed> the object itself when there is nothing to mask in it */
    private function object(object $value, int $depth): object|array
    {
        if ($value instanceof \Throwable || $value instanceof \JsonSerializable || $value instanceof \DateTimeInterface || $value instanceof \UnitEnum) {
            return $value;
        }

        $properties = get_object_vars($value);
        $redacted = $this->fields($properties, $depth + 1);

        return $redacted === $properties ? $value : $redacted;
    }

    private static function isSensitive(string $name): bool
    {
        return preg_match(self::SENSITIVE_NAME, $name) === 1;
    }
}
