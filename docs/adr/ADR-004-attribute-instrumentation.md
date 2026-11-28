# ADR-004: PHP 8.4 Attribute-Based Instrumentation

**Status:** Accepted — revised 2026-09-29
**Date:** 2026-03-04
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Manual instrumentation is verbose and easy to get wrong (spans never ended, exceptions never recorded). The ecosystem already declares behavior with PHP attributes (Validator, Sanitizer, PropertyInspector).

## Decision

Four attributes declare intent on methods: `#[Traced]`, `#[Metered]`, `#[Logged]` and the meta-attribute `#[Observable]`, which expands into the other three.

`ServiceInstrumentor` reads them once with reflection (public, non-static, non-abstract methods; the constructor is skipped) and produces `InstrumentedCallable` wrappers:

```
scan(Class)            → array<method, MethodMetadata>
wrapMethod(obj, name)  → ?InstrumentedCallable
createProxy(obj)       → obj (nothing annotated) | ObservabilityProxy
```

A wrapped call starts a span, times the call, increments `{name}_total` / `{name}_errors_total`, records `{name}_duration_ms` and logs entry/exit. Success leaves the span status Unset; an exception sets Error and adds an `exception` event (ADR-009).

`ObservabilityProxy` is **explicit**: it is not a subtype of the wrapped service, so it is used where the caller owns the call site or resolved through an alias id (ADR-008).

## Alternatives Considered

- **Bytecode/AOP interception** — needs an extension or code generation.
- **Hand-written decorators** — one class per service.
- **PropertyInspector** — built for property attributes, not method calls.

## Consequences

- Reflection runs once per class, not per call.
- `#[Observable]` keeps high-value methods to one annotation.
- Arguments/results are recorded only when asked (`recordArgs`, `logArgs`), strings capped at 256 characters.
- Transparent instrumentation of type-hinted dependencies is out of scope until generated decorators exist (ADR-008).

## ARFA 1.3

- **P5:** annotated methods cannot forget to end a span or count an error.
- **P1:** `MethodMetadata` and the attributes are `final readonly`.

## References

- PHP RFC: Attributes v2 — https://wiki.php.net/rfc/attributes_v2
- ADR-008, ADR-009
