# ADR-006: Non-Blocking Telemetry Export via Queue

**Status:** Accepted — revised 2026-09-29 — amended by ADR-013
**Date:** 2026-03-04
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Even batched, the flush at the end of a request blocks on HTTP I/O. The first queue implementation encoded spans with `json_encode()`; `SpanImpl` keeps its state in private properties, so every span arrived as `{}` and the worker exported nothing.

## Decision

`QueueExporter` moves export I/O to a worker process:

```
request: export($spans) → serialize() → queue->push(channel, payload)
worker:  queue->pop(channel) → unserialize(allowed_classes) → delegate->export()
```

- Payloads use `serialize()`; the worker restores them with an explicit `allowed_classes` list (`QueueExporter::SPAN_CLASSES`). Objects of other classes become `__PHP_Incomplete_Class` and are dropped.
- `runWorker(..., shouldStop: Closure)` lets supervisors and tests end the loop; without it the loop runs until the process is stopped.
- A failed enqueue falls back to the in-memory buffer and `export()` returns `false`.
- Without a queue the exporter buffers in memory until `flush()`/`shutdown()` (tests, single-process scripts).

## Security

`allowed_classes` limits which classes can be instantiated, but the PHP manual still advises against unserializing untrusted input. The queue must be trusted infrastructure (authenticated broker, private network).

## Consequences

- The request thread only serializes and pushes.
- Export latency moves to the worker; queue depth is visible through `$pendingCount` (in-memory mode) or the broker.
- A separate supervised worker process is required.

## ARFA 1.3

- **P5:** telemetry keeps flowing when the backend is slow.
- P2 (Reactive Flow) is **not** claimed: the component declares Level 1.

## References

- PHP manual — `unserialize()` and the `allowed_classes` option
- ADR-003, ADR-007

## Amendment (2026-10-01)

The transport is the local `Contract\TelemetryQueue` port (`push`, `pop`). The worker loop moved from `QueueExporter::runWorker()` to `QueueWorker::run(?\Closure $shouldStop)`, configured by `QueueWorkerOptions` (channel, batch size, poll interval, allowed classes) and an injectable sleeper. Payloads are still restricted by `allowed_classes`; signing them (Spec V4.3.3 §23.4) is pending.
