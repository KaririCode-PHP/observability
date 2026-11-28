# ADR-001: Three Pillars Observability Architecture

**Status:** Accepted
**Date:** 2026-03-03
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

The KaririCode ecosystem needs a unified observability solution that covers logging, metrics, and distributed tracing — the "three pillars" of observability — without coupling application code to specific backends. Individual components (Cache, Router, EventDispatcher, DependencyInjection) already have ad-hoc logging; there is no standardized way to correlate a log entry with the span that produced it or the metric it incremented.

## Decision

Adopt the three-pillar model with a unified `Observability` facade (`ObservabilityFacade`) that delegates to specialized `Logger`, `MetricCollector`, and `Tracer` implementations. Cross-pillar correlation is achieved automatically via shared trace context — trace_id and span_id are injected into every log entry by `ContextEnrichmentProcessor` and can be attached to metric exemplars via `Exemplar::fromContext()`.

### Design Principles

1. **Single facade, independent backends** — `ObservabilityFacade` composes Logger + MetricCollector + Tracer. Replacing any pillar requires only swapping the concrete instance.
2. **Correlation by default** — Every log entry carries `trace_id` and `span_id`. Prometheus exemplars link histogram buckets to specific traces.
3. **Graceful degradation** — Export failures never propagate to application code. A failing exporter drops data silently (ADR-003).
4. **Zero mandatory dependencies** — The component works standalone with `kariricode/contract` only. All ecosystem integrations are optional.

### Alternatives Considered

- **OpenTelemetry PHP SDK**: Full-featured but requires `ext-opentelemetry` (C extension), doesn't integrate with KaririCode's ProcessorPipeline or DI container, and adds ~2MB to vendor.
- **Separate packages per pillar**: Lower coupling but loses automatic correlation — the primary value proposition.
- **PSR-3 only (logging)**: Insufficient — no metrics or tracing. Observability without traces is blind to latency distribution.

## Consequences

- Application code depends on a single `Observability` interface, reducing boilerplate from 3 injections to 1.
- Backend swapping (Prometheus → Datadog, Jaeger → Zipkin) requires only changing exporter configuration.
- Log entries always carry trace context, enabling jump-to-trace workflows in Grafana, Datadog, and Jaeger.
- The component is ARFA 1.3 Level 1 (Structural): P1 (immutable value objects), P4 (protocol-agnostic bridges), P5 (continuous observability by design).
- Any KaririCode component can accept `?Logger`, `?MetricCollector`, `?Tracer` as optional constructor parameters for progressive observability adoption.

## References

- Beyer, B. et al. (2016). *Site Reliability Engineering*. O'Reilly. Chapter 6: Monitoring Distributed Systems.
- OpenTelemetry Specification 1.0 — https://opentelemetry.io/docs/specs/
- ARFA 1.3 §P5: Continuous Observability
- Sigelman, B.H. et al. (2010). "Dapper, a Large-Scale Distributed Systems Tracing Infrastructure." Google Technical Report.
