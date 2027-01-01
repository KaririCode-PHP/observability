<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Redaction;

/**
 * Reads the fields of one log entry once, for one of two ends:
 *
 * - to mask them with the rule of a Redactor. An object with nothing to mask
 *   stays the object it is, and one that gives itself another form (an
 *   exception, a date, an enum, a JsonSerializable) stays too;
 * - with $asData, to give what JSON writes for them, so the result holds no
 *   object of the caller. Only an exception is masked here: its class, code,
 *   file, line, message, calls without their arguments, and public properties.
 *
 * It remembers the objects it saw: an object is read once, one found again
 * below itself is written as `[CIRCULAR <class>]`, and one found again
 * elsewhere as it was the first time. An object that throws while it is
 * read is written as `[UNREADABLE <class>]`. The elements of ArrayObject,
 * ArrayIterator and SplFixedArray follow the rule of properties. An object
 * is a JSON object, whatever its keys are and whether something was masked
 * in it or not; only SplFixedArray is a list.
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
 * property hooks; with $asData, calls jsonSerialize().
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

    /** The calls of an exception that are written; an endless recursion has many thousands. */
    private const int MAX_CALLS = 50;

    private int $left = self::MAX_ITEMS;

    private bool $masks;

    /**
     * What is written for each object, by spl_object_id(), and its number of
     * items. The object is kept too, so that PHP does not give its id to
     * another during the pass.
     *
     * @var array<int, array{object, mixed, int}>
     */
    private array $seen = [];

    public function __construct(
        private readonly Redactor $redactor,
        private readonly bool $asData = false,
    ) {
        $this->masks = !$asData;
    }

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

            $redacted[$name] = $this->masks && Redactor::isSensitive((string) $name) ? Redactor::MASK : $this->value($value, $depth);
        }

        return $redacted;
    }

    private function value(mixed $value, int $depth): mixed
    {
        return match (true) {
            is_string($value) => $this->masks ? $this->redactor->text($value) : $value,
            !is_array($value) && !is_object($value) => $this->asData ? self::scalar($value) : $value,
            $depth >= self::MAX_DEPTH => self::TOO_DEEP,
            is_array($value) => $this->fields($value, $depth + 1),
            default => $this->object($value, $depth + 1),
        };
    }

    /** What JSON cannot hold is named: a resource, and the numbers INF and NAN. */
    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            is_float($value) && is_nan($value) => 'NAN',
            is_float($value) && is_infinite($value) => $value > 0 ? 'INF' : '-INF',
            is_scalar($value) || $value === null => $value,
            default => '[' . get_debug_type($value) . ']',
        };
    }

    /** What is written for an object: the object itself when there is nothing to replace in it. */
    private function object(object $value, int $depth): mixed
    {
        if (!$this->asData && self::hasItsOwnForm($value)) {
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
        $written = $this->asData ? $this->data($value, $depth) : $this->properties($value, $depth);
        $this->seen[$id] = [$value, $written, $left - $this->left];

        return $written;
    }

    /** What json_encode() writes for an object, without the object; an enum without a value has its name. */
    private function data(object $value, int $depth): mixed
    {
        return match (true) {
            $value instanceof \UnitEnum => $value instanceof \BackedEnum ? $value : $value->name,
            $value instanceof \JsonSerializable && !$value instanceof \SplFixedArray => $this->ownForm($value, $depth),
            $value instanceof \Throwable => $this->failure($value, $depth),
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value),
            default => $this->properties($value, $depth),
        };
    }

    private function ownForm(\JsonSerializable $value, int $depth): mixed
    {
        try {
            $form = $value->jsonSerialize();
        } catch (\Throwable) {
            return self::unreadable($value);
        }

        return $form === $value ? $this->properties($value, $depth) : $this->value($form, $depth);
    }

    /**
     * An exception, whose text and properties can come from anywhere.
     *
     * @return array<array-key, mixed>
     */
    private function failure(\Throwable $failure, int $depth): array
    {
        $masks = $this->masks;
        $this->masks = true;
        $previous = $failure->getPrevious();
        $written = [
            ...$this->fields(get_object_vars($failure), $depth),
            'class' => get_debug_type($failure),
            'message' => $this->redactor->text($failure->getMessage()),
            'code' => $failure->getCode(),
            'file' => $failure->getFile(),
            'line' => $failure->getLine(),
            'trace' => self::calls($failure),
            ...($previous === null ? [] : ['previous' => $this->value($previous, $depth)]),
        ];
        $this->masks = $masks;

        return $written;
    }

    /** @return list<string> without the arguments, which can hold anything */
    private static function calls(\Throwable $failure): array
    {
        $trace = $failure->getTrace();
        $calls = [];

        foreach (array_slice(array: $trace, offset: 0, length: self::MAX_CALLS) as $index => $frame) {
            $calls[] = "#{$index} " . self::place($frame) . ' ' . self::name($frame, 'class') . self::name($frame, 'type') . self::name($frame, 'function');
        }

        $more = count($trace) - self::MAX_CALLS;

        return $more > 0 ? [...$calls, "... {$more} more frames"] : $calls;
    }

    /** @param array<array-key, mixed> $frame one element of getTrace() */
    private static function place(array $frame): string
    {
        return isset($frame['file'], $frame['line']) && is_string($frame['file']) && is_int($frame['line']) ? $frame['file'] . ':' . $frame['line'] : '[internal]';
    }

    /**
     * The name of an anonymous class goes on with a null byte and its path.
     *
     * @param array<array-key, mixed> $frame one element of getTrace()
     */
    private static function name(array $frame, string $part): string
    {
        return isset($frame[$part]) && is_string($frame[$part]) ? explode("\0", $frame[$part])[0] : '';
    }

    private function properties(object $value, int $depth): mixed
    {
        try {
            $properties = self::written($value);
        } catch (\Throwable) {
            return self::unreadable($value);
        }

        $redacted = $this->fields($properties, $depth);

        if (!$this->asData && $redacted === $properties) {
            return $value;
        }

        // A list would be a JSON list, and with nothing to mask the same object is a JSON object
        return array_is_list($redacted) && !$value instanceof \SplFixedArray ? new \ArrayObject($redacted) : $redacted;
    }

    /** A property hook or jsonSerialize() failed: what the object holds is unknown. */
    private static function unreadable(object $value): string
    {
        return '[UNREADABLE ' . get_debug_type($value) . ']';
    }

    /** Whether the object is left as it is; json_encode() writes the form it gives itself. */
    private static function hasItsOwnForm(object $value): bool
    {
        return $value instanceof \Throwable
            || $value instanceof \DateTimeInterface
            || $value instanceof \UnitEnum
            || ($value instanceof \JsonSerializable && !$value instanceof \SplFixedArray);
    }

    /** @return array<array-key, mixed> what json_encode() would write for the object */
    private static function written(object $value): array
    {
        return match (true) {
            // get_object_vars() does not show their elements. The cast does, and runs no getArrayCopy() that a class may
            // override; it also shows what a wrapped object keeps private, under names that start with a null byte.
            $value instanceof \ArrayObject, $value instanceof \ArrayIterator => array_filter(
                array: (array) $value,
                callback: static fn(int|string $name): bool => !str_starts_with((string) $name, "\0"),
                mode: \ARRAY_FILTER_USE_KEY,
            ),
            $value instanceof \SplFixedArray => $value->jsonSerialize(),
            default => get_object_vars($value),
        };
    }
}
