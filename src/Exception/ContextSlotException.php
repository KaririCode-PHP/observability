<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A value stored in a ContextStorage slot that is not of the slot's type —
 * a programming error, raised where it happens instead of as a missing
 * value on the next read.
 *
 * Example: `$storage->store(SpanContext::class, new \stdClass())` throws typeMismatch().
 */
final class ContextSlotException extends ObservabilityException implements Runtime
{
    public static function typeMismatch(string $type): self
    {
        return new self("The value stored under {$type} is not an instance of that type.", 8209);
    }
}
