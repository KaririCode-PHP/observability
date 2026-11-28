# REVIEW-001: Deep Code Review — Corrections Applied

> **Superseded by [REVIEW-002](REVIEW-002-verified-review.md).** This review was static only (no PHP runtime). Its claims that the 295 tests were compatible and that the scan_dirs boot path worked were wrong: the suite could not load, and the registered proxies were not type-compatible.

**Date:** 2026-03-08
**Reviewer:** Deep static analysis (cross-signature, dead-code, logic)
**Component:** KaririCode\Observability V4.0
**Scope:** Full source — ecosystem integrations, auto-instrumentation, providers

---

## Issues Found and Fixed

| # | Severity | File | Issue | Fix |
|---|---|---|---|---|
| 1 | **P0** | Provider + ClassDiscoveryScanner | `bootClassDiscovery` built the scanner with no `attributeDiscovery`, so `scan()` always threw `LogicException` (swallowed). The `instrumentation.scan_dirs` feature instrumented nothing — dead despite being documented. | Added `registerClassesInContainer()` (standalone, no dependency) and a `discovery` injection point. `boot()` now selects path by config keys. |
| 2 | **P0** | QueueExporter | `runWorker()` called `$pop($channel, timeout: 0)` — a named argument on a dynamic callable that throws if the driver's parameter isn't named `timeout`. | Positional `$pop($channel)` only; documented expected `pop(string): ?string` contract. `array_values()` guard on decoded payload. |
| 3 | P1 | TracingProcessor | Non-decorator `process()` had a `catch` block that was unreachable (a pass-through `return $input` cannot throw). | `try/finally` — dead catch removed; docstring clarifies it is a marker, `decorate()` is the wrapper. |
| 4 | P1 | MetricsProcessor | Same dead-catch on pass-through. | `try/finally`. |
| 5 | P1 | ObservabilityProcessor | Same dead-catch on pass-through. | `try/finally`. |
| 6 | P1 | QueueExporter | `flush()` queue-mode comment claimed "flush delegates to worker" but the code calls `delegate->flush()`. | Comment corrected to describe the no-op-for-symmetry behavior. |
| 7 | P2 | RateLimitedLogger | `$dropped` property declared mid-class, after methods. | Moved to the top with `$tokens`/`$lastRefill`. |
| 8 | P2 | ServiceInstrumentor | `scan()` enumerated static methods, abstract methods, and the constructor — `$service->$method(...)` fails for static. | Skips `isStatic()`, `isAbstract()`, `isConstructor()`. |
| 9 | P2 | ServiceInstrumentor | Inline FQN `\KaririCode\...\LogLevel` instead of an import. | Added `use ...Enum\LogLevel`; replaced three inline references. |
| 10 | P2 | ObservabilityProxy | Missing `__set` — property writes through the proxy were silently dropped. | Added `__set` delegating to the real service. |

## Verification

- 41 section markers — all exactly 72 chars
- `declare(strict_types=1)` — 99/99 files
- Brace balance — clean (PrometheusExporter apparent imbalance is Prometheus label syntax inside string literals)
- All 295 existing test methods remain signature-compatible; fixtures use only instance methods so the static-method filter changes no discovered set
- Contracts cross-checked: `Span::setStatus(string, string='')`, `Span::recordException(\Throwable)`, `Tracer::startSpan(string, SpanKind, ?Span)`, `MetricCollector::increment/histogram` — all call sites match

## Not Changed (verified correct)

- `TracerImpl::removeFromStack` — robust out-of-order span removal (searches stack, preserves order)
- `CircuitBreakingExporter` FSM — half-open allows unlimited probes in built-in mode (documented limitation; ecosystem mode adds concurrency control)
- Ecosystem callable assumptions (`execute`, `tryAcquire`, `push`, `pop`) — documented expected interfaces per dual-mode design (ADR-007)
