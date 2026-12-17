<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

/**
 * The interface a decorator implements and the class it wraps, which
 * DecoratorSourceGenerator carries through its rendering so that each
 * refusal names both at the line that finds it (Specification 4.8.1 §8.4,
 * E-074; ADR-022).
 *
 * Preconditions: none; the generator checks the pair before rendering.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `new DecorationTarget(OrderService::class, DbOrderService::class)`.
 *
 * References: ADR-008, ADR-022.
 *
 * @internal
 */
final readonly class DecorationTarget
{
    public function __construct(
        public string $interface,
        public string $implementation,
    ) {}
}
