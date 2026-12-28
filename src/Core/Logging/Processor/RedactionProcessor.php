<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Processor;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Core\Redaction\Redactor;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Masks personal and secret data in log messages and in the context, nested
 * arrays and the public properties of plain objects included.
 *
 * A context value is masked whole when its key names a secret (`password`,
 * `X-Api-Key`, `Authorization`, `private_key`). The other strings, and the
 * message, are searched for email addresses, CPF and CNPJ numbers, card
 * numbers, credentials in URLs and headers, private keys, Bearer tokens and
 * password, api_key and secret assignments; extraPatterns add more
 * (pattern => replacement).
 *
 * Preconditions: extra patterns are valid PCRE: a pattern that errors
 * (preg_replace() returns null) leaves the value unredacted, silently.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none; it returns a new LogEntry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $processor = new RedactionProcessor(['/\bACCT-\d{8}\b/' => '[ACCOUNT_REDACTED]']);
 *
 * $entry = $processor->process(LogEntry::create(
 *     LogLevel::Info,
 *     'Refund to ACCT-12345678 for ana@example.com',
 *     ['password' => 'hunter2'],
 * ));
 *
 * assert(str_contains($entry->message, '[ACCOUNT_REDACTED]'));
 * assert(!str_contains($entry->message, 'ana@example.com'));
 * assert($entry->context['password'] !== 'hunter2');
 * ```
 *
 * References: ADR-017, ADR-025; OWASP Logging Cheat Sheet (data to
 * exclude); LGPD art. 46.
 *
 * @api
 */
final class RedactionProcessor implements LogProcessor
{
    private readonly Redactor $redactor;

    /**
     * @param array<non-empty-string, string> $extraPatterns Additional regex → replacement pairs.
     */
    public function __construct(array $extraPatterns = [])
    {
        $this->redactor = new Redactor($extraPatterns);
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        return new LogEntry(
            level: $entry->level,
            message: $this->redactor->text($entry->message),
            context: $this->redactor->fields($entry->context),
            timestamp: $entry->timestamp,
            traceId: $entry->traceId,
            spanId: $entry->spanId,
            channel: $entry->channel,
        );
    }
}
