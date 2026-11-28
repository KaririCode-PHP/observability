# ADR-013: Resilience and transport ports with built-in fallbacks

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>
**Supersedes:** ADR-007 for circuit breaking, rate limiting, retries, queues and class discovery; amends ADR-005 and ADR-006

## Context

`CircuitBreakingExporter`, `RateLimitedLogger`, `QueueExporter` and `ClassDiscoveryScanner` accepted `?object` and probed it with `is_callable([$x, 'method'])`:

- the limiter was asked for a `tryAcquire()` that kariricode/rate-limiter 4.0.0 does not have;
- nothing was checked statically.

The two batch exporters had their own backoff loops.

kariricode/contract 2.10 (contract ADR-004) defines the resilience ports, and its SPEC §8.4 states the migration this package must make.

## Decision

1. **Contract ports, each optional, each with the built-in fallback kept:**

   | Class | Port | Behaviour |
   |---|---|---|
   | `CircuitBreakingExporter` | `?CircuitBreaker` | export and flush run through `execute()`; a `false` export becomes `ExportException` 8210 so the breaker counts it; a rejection drops the batch |
   | `RateLimitedLogger` | `?RateLimiter` | `attempt('observability.log')->allowed`; Error and above always pass; a limiter that throws lets the line through |
   | `BatchExporter`, `AsyncBatchExporter` | `?RetryPolicy` | attempts and waits through `ExportRetrier`, with `$attempt` counting failed calls as the contract defines |

   Built-in settings move to value objects:
   - `BreakerThresholds` and `LogRate`, validated with code 8208;
   - `ExponentialBackoffPolicy` (base × 2^(attempt−1) ± 25 %, capped, seeded through `Randomizer`) is the default `RetryPolicy`.
2. **Local port for the queue transport.** `Contract\TelemetryQueue` (`push`, `pop`), since the contract has no queue port. The worker loop leaves `QueueExporter` for `QueueWorker`, configured by `QueueWorkerOptions`.
3. **Typed closures where one call is the whole protocol:**
   - class discovery is `\Closure(class-string, list<string>): mixed`, e.g. `$discovery->discover(...)`;
   - configuration reading is `\Closure(string, mixed): mixed`.
4. **Sleeping is injectable:** `\Closure(int $ms): void`, default `usleep`, so tests never sleep.

## Consequences

- PHPStan and Psalm check every integration point.
- `method_exists()` and `is_callable([...])` are gone from `src`; `testNoDuckTyping` keeps it that way.
- `CircuitBreakingExporter::$state` is null with an ecosystem breaker: `isOpen()` may do I/O, and property hooks must not (E-007).
- Constructor shapes changed:
  - `CircuitBreakingExporter($delegate, ?CircuitBreaker, ?BreakerThresholds, ?Clock)`;
  - `RateLimitedLogger($delegate, ?RateLimiter, ?LogRate, ?Clock)`;
  - `BatchExporter($delegate, $batchSize, ?RetryPolicy, ?Closure)`;
  - `QueueWorker($delegate, TelemetryQueue, ?QueueWorkerOptions, ?Closure)`.
- Queue payloads are still PHP `serialize()` restricted by `allowed_classes`. Signing them (§23.4) is pending.

## References

- kariricode/contract 2.10 SPEC §2.2 and §8.4.
- Marc Brooker, "Exponential Backoff And Jitter", AWS Architecture Blog, 2015.
- Spec V4.3.3 §31.
