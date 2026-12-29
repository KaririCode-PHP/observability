# ADR-002: W3C Trace Context as Default Propagation

**Status:** Accepted
**Date:** 2026-03-03
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Distributed tracing requires context propagation across service boundaries. Multiple formats exist: W3C Trace Context, Zipkin B3 (single and multi-header), Jaeger, AWS X-Ray. The choice of default format determines interoperability with other services in polyglot environments.

## Decision

Use W3C Trace Context (https://www.w3.org/TR/trace-context/) as the default propagation format via `W3CTraceContext` propagator. Provide `B3Propagator` as an alternative for Zipkin-native environments. Both implement the `Propagator` contract — custom propagators can be added via composition.

### Header Format

```
traceparent: 00-{trace-id}-{parent-id}-{trace-flags}
             ^^  ^^^^^^^^   ^^^^^^^^^   ^^^^^^^^^^^
             ver 32 hex     16 hex      01 = sampled

tracestate: vendor1=value1,vendor2=value2
```

### Alternatives Considered

- **B3 as default**: Zipkin-specific. W3C Trace Context is vendor-neutral and supported by OpenTelemetry, Jaeger, Datadog, and New Relic.
- **Jaeger format**: Legacy. Jaeger itself now recommends W3C Trace Context.
- **No default (user must configure)**: Increases setup friction. Most users want distributed tracing to "just work."

## Consequences

- `traceparent` and `tracestate` headers are injected/extracted by default in `TracingMiddleware`.
- B3 propagation available for Zipkin-native environments via `B3Propagator`.
- `ContextStorage` carries the extracted upstream context, enabling `TracerImpl` to create child spans with the correct parent relationship.
- New propagation formats can be added by implementing `Propagator` without modifying existing code.

## References

- W3C Trace Context Specification: https://www.w3.org/TR/trace-context/
- W3C Trace Context Level 2 (tracestate): https://www.w3.org/TR/trace-context-2/
- OpenTelemetry Propagation: https://opentelemetry.io/docs/specs/otel/context/api-propagators/
- Zipkin B3 Propagation: https://github.com/openzipkin/b3-propagation

## ARFA 1.3

- **P4 (Protocol Agnostic)**: Propagators are transport-independent. The same `Propagator` contract serves HTTP headers, gRPC metadata, and AMQP properties.
- **P5 (Continuous Observability)**: Context propagation enables cross-service trace correlation — every operation is traceable across process boundaries.

## Amendment — 7.1.0 (2026-12-28)

The patterns of this package let a line break pass at the end of an identifier.
Since 7.1.0 a trace id (8200) or a span id (8201) that ends in one is refused.
The same holds for a request id (ADR-014), for which `RequestId::fromHeader()`
returns null, for a metric name (8220) and for the type of a security event
(8216, ADR-018). `W3CTraceContext` leaves out a `tracestate` with anything but
printable ASCII and tabs, and `B3Propagator` a parent id that is not 16
lowercase hexadecimal digits; the rest of the context stays.

7.0.0 took all of these. KaririCode Specification 4.11.0 §32.3 does not allow a
minor version to narrow what it accepts, and makes no exception for security. It
is therefore an exception of this package, and the README names it under
*Compatibility*. It does not wait for 8.0, because until then a text that is not
an identifier could reach a log or an outgoing call. An application trims an
identifier that it reads from a file.
