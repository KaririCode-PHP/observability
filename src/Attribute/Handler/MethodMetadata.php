<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;

/**
 * Extracted observability metadata from a single class method.
 *
 * Produced by {@see ServiceInstrumentor::scan()} and consumed by
 * the instrumented callable builder. Immutable snapshot of all
 * attribute data needed to instrument a method invocation.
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
