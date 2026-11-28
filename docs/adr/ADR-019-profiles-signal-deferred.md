# ADR-019: The profiles signal waits for OpenTelemetry Profiles to leave alpha

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Spec V4.3.3 E-038 reads ARFA 1.3 P5 (Continuous Observability) as four signals: logs, metrics, traces and profiles. This package implements the first three.

The state of OpenTelemetry Profiles, checked on 2026-10-01:

- The Profiling SIG announced the signal's public alpha in March 2026. It says the signal should not be used for critical production workloads.
- The data model shipped in OTLP proto v1.10.0.
- Collector support starts in v0.148.0, behind a feature gate.
- Language SDK APIs do not exist yet; in-process profiling is still in design.
- Most backends are still implementing ingestion.
- Correlation with traces goes through the trace and span IDs carried by the samples.

## Decision

1. **No in-process profiler, no profiles data model and no OTLP profiles exporter in 4.0.** An alpha wire format and the absence of an SDK API would mean shipping a format that can break between releases, with nothing standard to shape the PHP API on.
2. **Correlation is the contract this package offers now.** `CurrentContext::of($storage)` returns the trace and span IDs that a profiler outside the process — such as the OpenTelemetry eBPF profiler — or a PHP sampling profiler can attach to its samples. The same IDs reach logs (`ContextEnrichmentProcessor`) and metrics exemplars.
3. **P5 is declared partial** in QD-V433: three signals plus trace correlation for profiles.
4. **Revisit when OpenTelemetry Profiles reaches beta,** or when an OpenTelemetry SDK API for profiles exists — whichever comes first.

## Consequences

- No dependency is added and no unstable format is exposed.
- Teams that need profiles today run a profiler next to the application and correlate through the trace IDs; nothing in this package blocks that.
- E-038 stays an open item in QD-V433 until the revisit.

## References

- OpenTelemetry blog, "OpenTelemetry Profiles Enters Public Alpha" (2026).
- Uptrace, "OpenTelemetry Profiles: The Fourth Signal" (status table: OTLP v1.10.0, Collector v0.148.0, no SDK APIs).
- Spec V4.3.3 E-038; ARFA 1.3 P5.
