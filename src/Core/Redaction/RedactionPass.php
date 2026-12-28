<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Redaction;

/**
 * Masks the fields of one log entry with the rule of a Redactor, and
 * remembers the objects it saw: an object is read once, one found again
 * below itself is written as `[CIRCULAR <class>]`, and one found again
 * elsewhere as it was the first time. An object that throws while it is
 * read is written as `[UNREADABLE <class>]`.
 *
 * It writes at most 10,000 items, the elements of arrays and the properties
 * of objects at every level, an object counted each time it is written;
 * `[ITEM_LIMIT]` marks the cut. Without this limit the size of an entry
 * would grow with the paths through its objects, which has no practical end.
 *
 * Preconditions: one instance per entry.
 *
 * Thread-safety: holds the state of one entry.
 *
 * Side effects: reads the public properties of plain objects, which may run
 * property hooks.
 *
 * Example: `new RedactionPass(new Redactor())->fields(['pin' => 1])` is
 * `['pin' => '[SECRET_REDACTED]']`.
 *
 * References: ADR-025; CWE-532; CWE-770.
 *
 * @internal
 */
final class RedactionPass
{
    /** Deeper values are replaced whole, which also stops arrays that hold themselves. */
    private const int MAX_DEPTH = 32;

    private const int MAX_ITEMS = 10_000;

    private const string TOO_DEEP = '[DEPTH_LIMIT]';

    /** In place of the first item over the limit; the rest of its array or object is left out. */
    private const string TOO_MANY = '[ITEM_LIMIT]';

    private int $left = self::MAX_ITEMS;

    /**
     * What is written for each object, by spl_object_id(), and its number of
     * items. The object is kept too, so that PHP does not give its id to
     * another during the pass.
     *
     * @var array<int, array{object, object|array<array-key, mixed>|string, int}>
     */
    private array $seen = [];

    public function __construct(
        private readonly Redactor $redactor,
    ) {}

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $fields
     * @return array<TKey, mixed>
     */
    public function fields(array $fields, int $depth = 0): array
    {
        $redacted = [];

        foreach ($fields as $name => $value) {
            if ($this->left-- <= 0) {
                $redacted[$name] = self::TOO_MANY;

                break;
            }

            $redacted[$name] = Redactor::isSensitive((string) $name) ? Redactor::MASK : $this->value($value, $depth);
        }

        return $redacted;
    }

    private function value(mixed $value, int $depth): mixed
    {
        return match (true) {
            is_string($value) => $this->redactor->text($value),
            !is_array($value) && !is_object($value) => $value,
            $depth >= self::MAX_DEPTH => self::TOO_DEEP,
            is_array($value) => $this->fields($value, $depth + 1),
            default => $this->object($value, $depth + 1),
        };
    }

    /** @return object|array<array-key, mixed>|string the object itself when there is nothing to replace in it */
    private function object(object $value, int $depth): object|array|string
    {
        if ($value instanceof \Throwable || $value instanceof \JsonSerializable || $value instanceof \DateTimeInterface || $value instanceof \UnitEnum) {
            return $value;
        }

        $id = spl_object_id($value);

        if (isset($this->seen[$id])) {
            [, $written, $items] = $this->seen[$id];
            $this->left -= $items;

            return $this->left < 0 ? self::TOO_MANY : $written;
        }

        $this->seen[$id] = [$value, '[CIRCULAR ' . get_debug_type($value) . ']', 0];
        $left = $this->left;
        $written = $this->properties($value, $depth);
        $this->seen[$id] = [$value, $written, $left - $this->left];

        return $written;
    }

    /** @return object|array<array-key, mixed>|string */
    private function properties(object $value, int $depth): object|array|string
    {
        try {
            $properties = get_object_vars($value);
        } catch (\Throwable) {
            // A property hook failed: what the object holds is unknown.
            return '[UNREADABLE ' . get_debug_type($value) . ']';
        }

        $redacted = $this->fields($properties, $depth);

        return $redacted === $properties ? $value : $redacted;
    }
}
