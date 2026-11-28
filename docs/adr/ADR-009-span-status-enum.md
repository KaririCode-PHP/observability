# ADR-009: SpanStatus Enum and OpenTelemetry Status Semantics

**Status:** Accepted
**Date:** 2026-09-29
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Span status travelled as the strings `'ok'`, `'error'` and `'unset'` through about fifteen call sites. A typo (`'Error'`) silently became Unset in the OTLP payload. Instrumentation also set Ok on every successful call and HTTP spans set Ok for 4xx responses, which contradicts the OpenTelemetry guidance.

## Decision

- `enum SpanStatus { case Unset; case Ok; case Error; }` — pure (E-003).
- `Span::setStatus(SpanStatus $status, string $description = '')` — breaking change to the contract.
- `SpanImpl` follows the OpenTelemetry Trace API "Set Status" rules:
  - setting Unset is ignored;
  - Ok is final — later attempts are ignored;
  - the description is kept only for Error;
  - nothing changes after `end()`.
- Instrumentation (`InstrumentedCallable`, pipeline decorators) leaves successful spans Unset and sets Error on exceptions.
- HTTP server spans (`TracingMiddleware`, `ObservabilityBridge`) set Error only for 5xx; 4xx stays Unset, per the HTTP semantic conventions.
- The OTLP code (0/1/2) is mapped inside `OtlpJsonExporter`; the enum knows no wire format (P4).

## Consequences

- Invalid statuses are compile-time errors.
- Callers passing strings must migrate; the conformance suite rejects `setStatus('…')`.
- `SpanEndedEvent::$status` carries the enum.

## ARFA 1.3

- **P4:** status is transport-neutral; exporters map it.
- **P5:** error spans are unambiguous for alerting.

## References

- OpenTelemetry Trace API — Set Status: https://opentelemetry.io/docs/specs/otel/trace/api/#set-status
- OpenTelemetry semantic conventions — HTTP span status
