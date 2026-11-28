# ADR-011: Span Data as PHP 8.4 Properties

**Status:** Accepted
**Date:** 2026-09-29
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

The `Span` contract exposed identity through accessor methods (`traceId()`, `name()`, `spanContext()`) and `SpanImpl` exposed its export view the same way (`status()`, `attributes()`, `events()`). Spec V4.0 prefers properties with hooks or asymmetric visibility over accessor methods wherever PHP allows them; only readonly classes, which cannot declare hooks (E-002), keep methods. A probe confirmed that PHPUnit 11.5 can double interfaces with property hooks, so tooling is not a constraint.

## Decision

- `Span` declares interface properties: `$traceId`, `$spanId`, `$parentSpanId`, `$name`, `$kind`, `$spanContext` (`{ get; }`).
- `SpanImpl` and `NoopSpan` implement identity with `public readonly` promoted properties and side-effect-free `get` hooks derived from the context (E-007).
- `SpanImpl` exposes `$status`, `$statusDescription`, `$attributes`, `$events`, `$endNano` as `public private(set)` and `$startNano` as `public readonly`.
- Behaviour stays in methods: `setAttribute()`, `addEvent()`, `setStatus()`, `end()`, `isRecording()`, `durationNanoseconds()` (time-dependent).
- `TracerImpl::$resource` and `$sampler` became `public readonly`.

Services whose values are scoped or aggregated (`ContextStorage` per fiber, metric accumulators) keep query methods.

## Consequences

- Breaking change for callers: `$span->traceId()` → `$span->traceId`.
- Exporters read span data without method calls; external code cannot mutate it.
- Psalm 6 reports virtual properties as uninitialized; those eight are exempted in `psalm.xml`.

## References

- PHP RFC: Property hooks (PHP 8.4); PHP RFC: Asymmetric visibility v2 (PHP 8.4)
- ADR-009
