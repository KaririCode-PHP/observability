# ADR-007: Dual-Mode Ecosystem Integration Pattern

**Status:** Superseded by ADR-012 and ADR-013 (2026-10-01); accepted 2026-03-04
**Date:** 2026-03-04
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

KaririCode\Observability integrates with 10 ecosystem packages (CircuitBreaker, RateLimiter, Queue, ClassDiscovery, EventDispatcher, ProcessorPipeline, Cache, Configurator, Router, DependencyInjection). Each integration adds value, but requiring any of them as a hard dependency would violate the zero-dependency principle established in ADR-001.

Users fall into two camps:
1. **Full ecosystem** — Running the complete KaririCode stack. Want deep integration with circuit breakers, queues, and auto-discovery.
2. **Standalone** — Using Observability in a non-KaririCode project or with minimal dependencies. Need core functionality without pulling in 10 packages.

## Decision

Every integration class implements a **dual-mode** pattern:

1. **Ecosystem mode** — Accepts the real KaririCode package instance via constructor. Full features.
2. **Standalone mode** — Falls back to a built-in lightweight implementation when the ecosystem package is absent.

### Constructor Pattern

```php
use KaririCode\Observability\Contract\Exporter;

final class CircuitBreakingExporter implements Exporter
{
    public function __construct(
        private readonly Exporter $delegate,
        private readonly ?object $circuitBreaker = null,  // Ecosystem mode
        private readonly int $failureThreshold = 5,       // Standalone mode
        private readonly int $cooldownSeconds = 30,
    ) {}
}
```

When `$circuitBreaker` is provided, the class delegates to it. When `null`, it uses its own lightweight FSM.

### Detection Heuristic

Integration classes never call `class_exists()` to detect packages. The mode is determined solely by which constructor parameters are provided. This avoids implicit magic and makes the integration explicit and testable.

### Fail-Open Philosophy

All integrations follow a fail-open pattern:
- `CircuitBreakingExporter`: Falls back to direct export if CB logic fails.
- `RateLimitedLogger`: Error+ levels always pass through regardless of rate limit.
- `QueueExporter`: Falls back to in-memory buffer if queue is unavailable.
- `ClassDiscoveryScanner`: Silently skips if discovery fails — never breaks boot.

### Alternatives Considered

- **Hard dependency on ecosystem packages**: Violates zero-dependency principle. Users pulling in just Observability would get 10 transitive dependencies.
- **Separate packages per integration** (`kariricode/observability-circuit-breaker`): Package proliferation. 10 extra Composer packages with 1 file each.
- **Feature flags via config**: Implicit. Hard to test. Dual-mode via constructor is explicit and type-safe.

## Consequences

- Zero mandatory dependencies beyond `kariricode/contract`.
- `composer.json` uses `suggest` section to recommend ecosystem packages.
- Each integration is independently testable in both modes.
- The standalone implementations are intentionally simple (30-50 lines) — they cover the common case but lack advanced features (sliding windows, persistent state, distributed rate limiting).
- Users can progressively adopt ecosystem packages without code changes — just inject the real instance.

## References

- ADR-001: Three Pillars Observability Architecture (zero-dependency principle)
- ADR-005: Circuit Breaker for Export Backend Resilience
- ADR-006: Non-Blocking Telemetry Export via Queue
- Fowler, M. (2004). "Inversion of Control Containers and the Dependency Injection pattern." (Constructor injection as configuration mechanism)

## ARFA 1.3

- **P4 (Protocol Agnostic)**: Dual-mode ensures the component works in any environment — full ecosystem or standalone, PHP-FPM or Swoole.
- **P5 (Continuous Observability)**: No ecosystem integration failure degrades observability. The fail-open guarantee means the application always has some level of telemetry.

## Amendment (2026-10-01)

Duck typing is gone. Each integration point now uses a typed alternative:

| Integration point | Typed replacement | Defined in |
|---|---|---|
| Container | `DI\BindableContainer` and `DI\ServiceProvider` | ADR-012 |
| Request context | `Context\ContextStorage` | ADR-012 |
| Configuration | `Configuration\ConfigProvider` and a typed reader closure | ADR-012 |
| Breaker, limiter, retries | `CircuitBreaker`, `RateLimiter`, `RetryPolicy` (contract 2.10) | ADR-013 |
| Queue | the local `TelemetryQueue` port | ADR-013 |
| Class discovery | a typed finder closure | ADR-013 |

The dual mode itself survives: every port is optional, and the built-in fallback runs without it. `testNoDuckTyping` forbids `method_exists()` and `is_callable([...])` in `src`.
