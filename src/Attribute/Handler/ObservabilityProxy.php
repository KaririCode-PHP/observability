<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Attribute\InstrumentedCallable;

/**
 * Stands in for a service so that its annotated methods are instrumented and
 * every other call reaches it unchanged.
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
 *
 * Preconditions: callers use it as `object`, never where the service's own
 * type is declared.
 *
 * Thread-safety: immutable references; the wrapped service keeps its own
 * rules.
 *
 * Side effects: the instrumented calls record telemetry; the others only
 * delegate.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ObservabilityProxy;
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * final class Payments
 * {
 *     #[Metered(metricName: 'charge')]
 *     public function charge(int $cents): string { return "charged {$cents}"; }
 *
 *     public function currency(): string { return 'EUR'; }
 * }
 *
 * $metrics = new MetricRegistry();
 * $payments = (new ServiceInstrumentor(metrics: $metrics))->createProxy(new Payments());
 *
 * assert($payments instanceof ObservabilityProxy && $payments->unwrap() instanceof Payments);
 * assert($payments->charge(500) === 'charged 500' && $payments->currency() === 'EUR');
 * assert(array_keys($metrics->collect()->counters) === ['charge_total']);
 * ```
 *
 * References: ADR-008; GoF, Proxy.
 *
 * @api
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

        /** @psalm-suppress MixedMethodCall dynamic dispatch is what a proxy does; Psalm cannot type a method called by name (E-077) */
        return $this->delegate->{$name}(...$arguments);
    }

    /** The wrapped service, for property access and identity checks. */
    public function unwrap(): object
    {
        return $this->delegate;
    }
}
