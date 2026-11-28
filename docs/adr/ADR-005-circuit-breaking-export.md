# ADR-005: Circuit Breaker for Export Backend Resilience

**Status:** Accepted — revised 2026-09-29 — amended by ADR-013
**Date:** 2026-03-04
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

During a sustained backend outage every batch pays the full retry cost (connect timeouts, request building) although the outcome is always failure.

## Decision

`CircuitBreakingExporter` wraps any exporter with a three-state machine:

```
Closed ──threshold──► Open ──cooldown──► HalfOpen ──success──► Closed
                       ▲                    │
                       └──────failure───────┘
```

- `CircuitState` is a pure enum (E-003).
- `public private(set) int $consecutiveFailures` — asymmetric visibility.
- `public ?CircuitState $state { get => … }` — a virtual property derived from the counter and the elapsed time. Reading it mutates nothing (E-007): HalfOpen is computed, not stored.
- Open fast-fails `export()` and `flush()` without touching the delegate. Delegate exceptions count as failures.
- Ecosystem mode: an object exposing `execute(callable): mixed` (kariricode/circuit-breaker) makes the decision; `$state` is then `null`. An object without `execute()` fails open (ADR-007).
- Enabled from the Provider with `tracing.circuit_breaker` (`true` or a breaker instance), `cb_threshold`, `cb_cooldown`; the Provider passes its clock.

## Consequences

- No I/O against a dead backend until the cooldown expires; one probe decides.
- Built-in mode keeps no sliding window and no state across processes (PHP-FPM restarts it per request).
- Time comes from an injected `Clock` (`SystemClock` by default); `FrozenClock` tests cover Closed → Open → HalfOpen → Open → Closed without sleeping.

## ARFA 1.3

- **P5:** `$state` and `$consecutiveFailures` expose the breaker's health.

## References

- Nygard, M. (2018). *Release It!*, 2nd ed., ch. 5.
- Fowler, M. (2014). "CircuitBreaker." https://martinfowler.com/bliki/CircuitBreaker.html
- ADR-003, ADR-007

## Amendment (2026-10-01)

The ecosystem breaker is typed as `KaririCode\Contract\Resilience\CircuitBreaker` (contract 2.9). Export and flush run through `execute()`, and a `false` export is converted to `ExportException` 8210 so the breaker counts it. The built-in thresholds moved to the `BreakerThresholds` value object (failureThreshold ≥ 1, cooldownSeconds ≥ 0; code 8208).
