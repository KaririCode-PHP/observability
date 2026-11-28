<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging\Processor;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Masks PII and sensitive data in log messages and context values.
 *
 * Detects and redacts: emails, CPFs, credit card numbers, Bearer tokens,
 * API keys, and custom patterns via constructor injection.
 */
final class RedactionProcessor implements LogProcessor
{
    /** @var array<non-empty-string, string> Pattern → replacement */
    private readonly array $patterns;

    /**
     * @param array<non-empty-string, string> $extraPatterns Additional regex → replacement pairs.
     */
    public function __construct(array $extraPatterns = [])
    {
        $this->patterns = array_merge([
            '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/' => '[EMAIL_REDACTED]',
            '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/'                     => '[CPF_REDACTED]',
            '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/'             => '[CNPJ_REDACTED]',
            '/\b\d{4}[\s-]?\d{4}[\s-]?\d{4}[\s-]?\d{4}\b/'           => '[CARD_REDACTED]',
            '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i'                      => 'Bearer [TOKEN_REDACTED]',
            '/(?:api[_-]?key|apikey|secret)["\']?\s*[:=]\s*["\']?[A-Za-z0-9\-._]{8,}/i' => '[API_KEY_REDACTED]',
        ], $extraPatterns);
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $message = $this->redact($entry->message);
        $context = $this->redactArray($entry->context);

        return new LogEntry(
            $entry->level,
            $message,
            $context,
            $entry->timestamp,
            $entry->traceId,
            $entry->spanId,
            $entry->channel,
        );
    }

    private function redact(string $value): string
    {
        foreach ($this->patterns as $pattern => $replacement) {
            $value = preg_replace($pattern, $replacement, $value) ?? $value;
        }
        return $value;
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $data
     * @return array<TKey, mixed>
     */
    private function redactArray(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $result[$key] = $this->redact($value);
            } elseif (is_array($value)) {
                $result[$key] = $this->redactArray($value);
            } else {
                $result[$key] = $value;
            }
        }
        return $result;
    }
}
