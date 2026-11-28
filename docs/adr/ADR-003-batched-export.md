# ADR-003: Batched Export with Graceful Degradation

**Status:** Accepted — revised 2026-09-29
**Date:** 2026-03-03
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Exporting on every span adds network latency to the request path, export backends go down, and in PHP-FPM every object dies with the request. The first implementation lost data twice: the Provider exported to a `NullExporter` it could not replace, and `shutdown()` only exported finished spans into `BatchExporter`, whose buffer was then discarded with the request.

## Decision

Spans leave the process through one chain, built once by `ObservabilityServiceProvider::exporterFactory()` and used by the tracer:

```
TracerImpl (batch_size) → BatchExporter → [CircuitBreakingExporter] → exporter
```

- `exporter` is `tracing.exporter` (any `Exporter`), an `OtlpJsonExporter` for `tracing.otlp_endpoint`, or `NullExporter`.
- `Tracer::flush()` exports finished spans **and** calls `flush()` on the chain, so no batching layer holds the tail of a request (OpenTelemetry SDK `ForceFlush` semantics).
- The Provider registers one shutdown function: `Observability::shutdown()` (drain) then `Exporter::shutdown()` (release).
- No signal handlers are installed. Long-running runtimes call `Observability::shutdown()` from their own SIGTERM handling; a library must not take the process signal away from the host application.

### Failure policy

1. Retry: `BatchExporter` retries a batch twice (10 ms, 20 ms); `AsyncBatchExporter` adds exponential backoff with jitter.
2. Circuit break: `CircuitBreakingExporter` stops I/O against a dead backend (ADR-005).
3. Drop: the batch is discarded. `Span::end()`, `Tracer::flush()` and shutdown never throw into application code.

Only sampled spans enter the chain; RECORD_ONLY and dropped spans never leave the process.

## Consequences

- Request latency does not include export I/O until the batch threshold or the end of the request.
- A backend outage costs telemetry, never application errors.
- A tracer without an exporter keeps nothing (previously it retained every span and leaked memory in workers).
- Persistent runtimes that never exit must call `shutdown()` themselves — documented in the README.

## ARFA 1.3

- **P5 (Continuous Observability):** telemetry reaches the backend without making the application depend on it.

## References

- OpenTelemetry Trace SDK — Span Processor `ForceFlush`/`Shutdown`: https://opentelemetry.io/docs/specs/otel/trace/sdk/
- PHP manual — `register_shutdown_function`
- ADR-005, ADR-006, ADR-010
