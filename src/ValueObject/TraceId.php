<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Exception\InvalidTraceContextException;

/**
 * 128-bit trace identifier, stored as 32 lowercase hex characters.
 *
 * The constructor normalizes the case and rejects anything else, including
 * the all-zero id that W3C Trace Context reserves as invalid.
 *
 * Preconditions: 32 hex characters, not all zero, else
 * InvalidTraceContextException 8200.
 *
 * Thread-safety: immutable.
 *
 * Side effects: generate() draws randomness from the IdGenerator.
 *
 * Example: `(string) TraceId::generate()   // 'a3f0…' (32 characters)`
 *
 * References: W3C Trace Context Level 1 §3.2.2.3; ADR-002.
 *
 * @api
 */
final readonly class TraceId
{
    private const int HEX_LENGTH = 32;
    private const string INVALID = '00000000000000000000000000000000';

    public string $value;

    public function __construct(string $hex)
    {
        $normalized = strtolower($hex);

        if (strlen($normalized) !== self::HEX_LENGTH || !ctype_xdigit($normalized)) {
            throw InvalidTraceContextException::invalidTraceId();
        }

        if ($normalized === self::INVALID) {
            throw InvalidTraceContextException::invalidTraceId();
        }

        $this->value = $normalized;
    }

    public static function generate(?IdGenerator $ids = null): self
    {
        return new self(($ids ?? new IdGenerator())->traceId());
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
