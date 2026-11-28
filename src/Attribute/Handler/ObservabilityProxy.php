<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Attribute\InstrumentedCallable;

/**
 * Explicit proxy: annotated methods run through {@see InstrumentedCallable},
 * every other call goes straight to the wrapped service.
 *
 * It is NOT a subtype of the wrapped service. PHP cannot intercept calls on
 * a `final` class without generating code, and KaririCode classes are final
 * by default (Spec V4.3.3 E-006). Use it where you own the call site, or
 * resolve it through
 * {@see \KaririCode\Observability\Integration\ClassDiscoveryScanner::proxyId()};
 * never inject it where the service type is declared (ADR-008).
 *
 * `__call` is the proxy mechanism itself and the only magic method in the
 * component. Property access is deliberately not forwarded — use unwrap().
 */
final class ObservabilityProxy
{
    /** @param array<string, InstrumentedCallable> $instrumented method name → wrapper */
    public function __construct(
        private readonly object $delegate,
        private readonly array $instrumented,
    ) {}

    /** @param array<int|string, mixed> $arguments */
    public function __call(string $name, array $arguments): mixed
    {
        if (isset($this->instrumented[$name])) {
            return ($this->instrumented[$name])(...$arguments);
        }

        /** @psalm-suppress MixedMethodCall dynamic dispatch is what a proxy does */
        return $this->delegate->{$name}(...$arguments);
    }

    /** The wrapped service, for property access and identity checks. */
    public function unwrap(): object
    {
        return $this->delegate;
    }
}
