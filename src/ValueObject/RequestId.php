<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use Random\Randomizer;

/**
 * Correlation ID of one request, as received in a request header or
 * freshly generated.
 *
 * A client-supplied ID is kept only when it is 1–128 characters of
 * [A-Za-z0-9._-]; anything else could inject text into every log line of
 * the request (A09:2025), so a new ID replaces it.
 *
 * Preconditions: none; fromHeader() returns null for an empty or malformed
 * header.
 *
 * Thread-safety: immutable.
 *
 * Side effects: generate() consumes 16 random bytes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\ValueObject\RequestId;
 *
 * $received = RequestId::fromHeader('req-8f31');
 * $rejected = RequestId::fromHeader("abc\r\nSet-Cookie: x");
 *
 * $requestId = $rejected ?? RequestId::generate();
 *
 * assert($received?->value === 'req-8f31' && $rejected === null);
 * assert(strlen($requestId->value) === 32);
 * ```
 *
 * References: ADR-012, ADR-014; OWASP Top 10 A09:2025.
 *
 * @api
 */
final readonly class RequestId
{
    private const string PATTERN = '/^[A-Za-z0-9._-]{1,128}\z/';

    private function __construct(
        public string $value,
    ) {}

    public static function fromHeader(string $header): ?self
    {
        return preg_match(self::PATTERN, $header) === 1 ? new self($header) : null;
    }

    public static function generate(Randomizer $randomizer = new Randomizer()): self
    {
        return new self(bin2hex($randomizer->getBytes(16)));
    }
}
