<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Exception\InvalidTraceIdException;

/**
 * 128-bit trace identifier, stored as 32 lowercase hex characters.
 *
 * The constructor normalizes the case and rejects anything else, including
 * the all-zero id that W3C Trace Context reserves as invalid.
 *
 * Preconditions: 32 hex characters, not all zero, else
 * InvalidTraceIdException.
 *
 * Thread-safety: immutable.
 *
 * Side effects: generate() draws randomness from the IdGenerator.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\ValueObject\TraceId;
 *
 * $id = new TraceId('4BF92F3577B34DA6A3CE929D0E0E4736');
 *
 * assert((string) $id === '4bf92f3577b34da6a3ce929d0e0e4736');
 * assert($id->equals(new TraceId($id->value)));
 * assert(!$id->equals(TraceId::generate()));
 * ```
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
            throw InvalidTraceIdException::malformed();
        }

        if ($normalized === self::INVALID) {
            throw InvalidTraceIdException::malformed();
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
