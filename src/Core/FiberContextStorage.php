<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Exception\ContextSlotException;

/**
 * Default ContextStorage of kariricode/contract 2.11: one set of typed
 * slots per fiber, plus one for code running outside any fiber.
 *
 * Fibers are WeakMap keys, so a finished fiber takes its context with it.
 * Under PHP-FPM and the CLI this is the request context. Under Swoole,
 * RoadRunner or FrankenPHP workers, bind the runtime's ContextStorage
 * instead: the runtime owns the request scope and calls clear() when it
 * ends (contract 2.11, Spec V4.3.3 §12). The provider prefers a binding
 * that already exists.
 *
 * Preconditions: a slot is named by the class of the value it holds; a
 * value of another type throws ContextSlotException 8209.
 *
 * Thread-safety: per fiber by construction; one instance serves the whole
 * process.
 *
 * Side effects: store() and clear() change the current fiber's slots only.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 *
 * $storage = new FiberContextStorage();
 * $storage->store(SpanContext::class, SpanContext::create());
 *
 * $fiber = new \Fiber(static fn() => $storage->find(SpanContext::class));
 * $fiber->start();
 *
 * assert($fiber->getReturn() === null);   // each fiber has its own slots
 * assert($storage->find(SpanContext::class) !== null);
 * ```
 *
 * References: ADR-012; Spec V4.3.3 §12.
 *
 * @api
 */
final class FiberContextStorage implements ContextStorage
{
    /** @var \WeakMap<object, array<string, object>> keyed by \Fiber */
    private \WeakMap $fibers;

    /** @var array<string, object> */
    private array $main = [];

    public function __construct()
    {
        /** @var \WeakMap<object, array<string, object>> $fibers the analysers type a new WeakMap as WeakMap<object, mixed>, whatever it will hold (E-077) */
        $fibers = new \WeakMap();
        $this->fibers = $fibers;
    }

    #[\Override]
    public function store(string $type, object $value): void
    {
        if (!is_a($value, $type)) {
            throw ContextSlotException::typeMismatch($type);
        }

        $fiber = \Fiber::getCurrent();
        if ($fiber === null) {
            $this->main[$type] = $value;

            return;
        }

        $slots = $this->slotsOf($fiber);
        $slots[$type] = $value;
        $this->fibers[$fiber] = $slots;
    }

    #[\Override]
    public function find(string $type): ?object
    {
        $fiber = \Fiber::getCurrent();
        $value = $fiber === null ? ($this->main[$type] ?? null) : ($this->slotsOf($fiber)[$type] ?? null);

        return $value instanceof $type ? $value : null;
    }

    #[\Override]
    public function clear(): void
    {
        $fiber = \Fiber::getCurrent();
        if ($fiber === null) {
            $this->main = [];

            return;
        }

        $this->fibers[$fiber] = [];
    }

    /** @return array<string, object> */
    private function slotsOf(object $fiber): array
    {
        $slots = $this->fibers->offsetExists($fiber) ? $this->fibers->offsetGet($fiber) : null;

        return $slots ?? [];
    }
}
