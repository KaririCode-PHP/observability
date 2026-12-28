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
 * `password=…` assignments. The public properties of a plain object and the
 * elements of an ArrayObject, ArrayIterator or SplFixedArray follow the rule
 * of names; an object with nothing to mask passes unchanged (RedactionPass
 * holds the limits of one entry).
 *
 * Preconditions: extra patterns are valid PCRE. A text that a pattern cannot
 * search (preg_replace() returns null: an invalid pattern, or a byte that is
 * not UTF-8 under the `u` modifier) is replaced whole by
 * `[REDACTION_FAILED]`.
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
    public const string MASK = '[SECRET_REDACTED]';

    /** In place of a text that a pattern could not search: what it holds is unknown. */
    private const string FAILED = '[REDACTION_FAILED]';

    private const string SENSITIVE_NAME = '/(?:password|passwd|pwd|passphrase|secret|token|api[^a-z0-9]*key|authorization|cookie'
        . '|session[^a-z0-9]*id|private[^a-z0-9]*key|credentials?|credit[^a-z0-9]*card|card[^a-z0-9]*number|cvv|ssn|cpf|cnpj)[^a-z0-9]*\z'
        . '|\A[^a-z0-9]*(?:auth|pin|rg)[^a-z0-9]*\z/i';

    /** A name that holds a password, or `token` where it is a key and not prose, up to its value. */
    private const string ASSIGNMENT = '(?:(?:password|passwd|pwd|passphrase)["\']?\s*+[:=]|token(?:["\']\s*+:|\s*+=))\s*+';

    /** The order matters: a password in a URL goes before the email address its host would complete. */
    private const array PATTERNS = [
        '~(://[^\s/:@]*):[^\s/@]+@~' => '$1:' . self::MASK . '@',
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|\z)/s' => '[PRIVATE_KEY_REDACTED]',
        '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/' => '[EMAIL_REDACTED]',
        '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/'                     => '[CPF_REDACTED]',
        '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/'             => '[CNPJ_REDACTED]',
        '/\b\d{4}[\s-]?\d{4}[\s-]?\d{4}[\s-]?\d{4}\b/'           => '[CARD_REDACTED]',
        '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i'                      => 'Bearer [TOKEN_REDACTED]',
        '/((?:authorization|cookie)["\']?\s*+[:=]\s*+["\']?+)(?!Bearer\s)[^\r\n"\']+/i' => '$1' . self::MASK,
        '/(?:api[_-]?key|apikey|secret)["\']?\s*[:=]\s*["\']?[A-Za-z0-9\-._]{8,}/i' => '[API_KEY_REDACTED]',
        '/(' . self::ASSIGNMENT . ')(["\'])(?:\\\\.|(?!\2)[^\\\\])*+/is' => '$1$2' . self::MASK,
        '/(' . self::ASSIGNMENT . ')(?!["\'])[^\s"\'&,;]+/i' => '$1' . self::MASK,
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
            $text = preg_replace(pattern: $pattern, replacement: $replacement, subject: $text);

            if ($text === null) {
                return self::FAILED;
            }
        }

        return $text;
    }

    /** The scalar of a span attribute, masked by its name or by what it holds. */
    public function attribute(string $name, string|int|float|bool $value): string|int|float|bool
    {
        if (self::isSensitive($name)) {
            return self::MASK;
        }

        return is_string($value) ? $this->text($value) : $value;
    }

    /**
     * The fields of one log entry, masked by their names and by what they hold.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $fields
     * @return array<TKey, mixed>
     */
    public function fields(array $fields): array
    {
        return $fields === [] ? [] : new RedactionPass($this)->fields($fields);
    }

    /** A name that cannot be compared counts as sensitive. */
    public static function isSensitive(string $name): bool
    {
        return preg_match(self::SENSITIVE_NAME, $name) !== 0;
    }
}
