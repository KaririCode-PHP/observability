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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Exception\ContextSlotException;
 *
 * $storage = new FiberContextStorage();
 *
 * try {
 *     $storage->store(SpanContext::class, new \stdClass());
 * } catch (ContextSlotException $refused) {
 *     assert($refused->type === SpanContext::class);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-012, ADR-021; Spec V4.3.3 §8.4.
 *
 * @api
 */
final class ContextSlotException extends RuntimeException
{
    /** The class the slot was read as. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ContextSlotTypeMismatch, message: $message);
    }

    public static function typeMismatch(string $type): self
    {
        $mismatch = new self('The value stored under ' . self::quote($type) . ' is not an instance of that type.');
        $mismatch->type = $type;

        return $mismatch;
    }
}
