<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A value stored in a ContextStorage slot that is not of the slot's type —
 * a programming error, raised where it happens instead of as a missing
 * value on the next read. Family Runtime; code 8209 (ObCode).
 *
 * Preconditions: the slot is named by its class (the type the slot holds).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$storage->store(SpanContext::class, new \stdClass())` throws typeMismatch().
 *
 * References: ADR-012, ADR-021; Spec V4.3.3 §8.4.
 *
 * @api
 */
final class ContextSlotException extends RuntimeException
{
    /** The class the slot was read as. */
    public private(set) string $type = '';

    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function typeMismatch(string $type): self
    {
        $mismatch = new self(ObCode::ContextSlotTypeMismatch, 'The value stored under ' . self::quote($type) . ' is not an instance of that type.');
        $mismatch->type = $type;

        return $mismatch;
    }
}
