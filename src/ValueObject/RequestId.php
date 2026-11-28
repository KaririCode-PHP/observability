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
 * Example: `RequestId::fromHeader($line) ?? RequestId::generate()`.
 */
final readonly class RequestId
{
    private const string PATTERN = '/^[A-Za-z0-9._-]{1,128}$/';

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
