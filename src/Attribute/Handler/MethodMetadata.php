<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;

/**
 * What to record for one method: the #[Traced], #[Metered] and #[Logged]
 * attributes found on it (an #[Observable] expanded into the three), and
 * the span name to use when the attribute names none.
 *
 * Produced by {@see ServiceInstrumentor::scan()} once per class and read by
 * InstrumentedCallable on every call.
 *
 * Preconditions: none; an absent attribute is null.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Traced;
 *
 * final class OrderService
 * {
 *     #[Traced]
 *     public function placeOrder(): void {}
 * }
 *
 * $metadata = (new ServiceInstrumentor())->scan(OrderService::class)['placeOrder'];
 *
 * assert($metadata->isTraced() && !$metadata->isMetered());
 * assert($metadata->defaultSpanName === 'order_service.place_order');
 * assert($metadata->qualifiedName() === 'OrderService::placeOrder');
 * ```
 *
 * References: ADR-004, ADR-016.
 *
 * @api
 */
final readonly class MethodMetadata
{
    public function __construct(
        public string $className,
        public string $methodName,
        public ?Traced $traced,
        public ?Metered $metered,
        public ?Logged $logged,
        public string $defaultSpanName,
    ) {}

    public function isTraced(): bool
    {
        return $this->traced !== null;
    }

    public function isMetered(): bool
    {
        return $this->metered !== null;
    }

    public function isLogged(): bool
    {
        return $this->logged !== null;
    }

    public function qualifiedName(): string
    {
        return "{$this->className}::{$this->methodName}";
    }
}
