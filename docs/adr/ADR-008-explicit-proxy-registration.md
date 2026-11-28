# ADR-008: Explicit Proxy, Alias Registration and Generated Decorators

**Status:** Accepted — revised 2026-09-29 (generated decorators implemented)
**Date:** 2026-09-29
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

`ObservabilityProxy` intercepts calls with `__call`; it is not a subtype of the wrapped service. KaririCode classes are `final` by default (E-006), so a subclass proxy is impossible, and PHP offers no runtime method interception. The first implementation declared `@return T&ObservabilityProxy` (false) and registered proxies in place of the service, so every consumer type-hinting the service received a `TypeError`.

## Decision

Two mechanisms, chosen by how the consumer depends on the service:

| Consumer depends on | Mechanism | Type-safe |
|---|---|---|
| an interface (DIP) | generated decorator (`DecoratorFactory`) bound to the interface id | yes |
| the concrete class | `ObservabilityProxy` under `observability.instrumented.{FQCN}` | no — explicit opt-in |

### Generated decorators

- `DecoratorSourceGenerator` emits a `final` class implementing the interface. Annotated methods go through their `InstrumentedCallable`; the others delegate directly. Signatures are copied from the implementation, so its defaults keep applying.
- The class name hashes the generated body: a signature change produces a new class and file, never a stale one.
- `DecoratorFactory` writes the file once (temp file + rename) and loads it with `require_once` — no `eval()`. `warmUp()` generates everything ahead of time (deploy step or DI compiler).
- Provider: `instrumentation.decorate` (interface → implementation) and `instrumentation.cache_dir`. The interface binding is replaced by the decorator; the implementation must resolve under its own class id.
- Rejected with 8205 (formerly 8252): anonymous implementations, interface properties, `static` returns, by-reference returns, instrumented methods with by-reference parameters, object defaults other than enum cases.

### Explicit proxy

`createProxy()` returns `T|ObservabilityProxy` (the service itself when nothing is annotated). The proxy exposes only `__call` and `unwrap()`; it is registered under an alias, never under the service id.

## Consequences

- No consumer receives an object of the wrong type.
- The cache directory holds executable PHP: it must be outside the web root and writable only by the deploy/runtime user — never a shared temp directory.
- Methods returning `self` return the inner instance, so fluent chains leave the decorator.
- Wiring `warmUp()` into the DependencyInjection compiler belongs to that package.

## ARFA 1.3

- **P5:** instrumentation without touching business code or consumer types.

## References

- ADR-004, ADR-007
