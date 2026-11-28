<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Exception\InvalidTraceContextException;
use KaririCode\Observability\Tracing\IdGenerator;

/**
 * 128-bit trace identifier conforming to W3C Trace Context §2.2.2.
 *
 * Stored as a 32-char lowercase hex string. Immutable per ARFA 1.3 P1.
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
