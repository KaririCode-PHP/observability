# Documentation — KaririCode\Observability

## Architecture Decision Records

| ADR | Title | Status |
|---|---|---|
| [ADR-001](adr/ADR-001-three-pillars.md) | Three-pillar architecture | Accepted |
| [ADR-002](adr/ADR-002-w3c-trace-context.md) | W3C Trace Context | Accepted |
| [ADR-003](adr/ADR-003-batched-export.md) | Batched export with graceful degradation | Accepted (revised) |
| [ADR-004](adr/ADR-004-attribute-instrumentation.md) | Attribute-based instrumentation | Accepted (revised) |
| [ADR-005](adr/ADR-005-circuit-breaking-export.md) | Circuit breaker for export | Accepted, amended by ADR-013 |
| [ADR-006](adr/ADR-006-queue-export.md) | Queue-based export | Accepted, amended by ADR-013 |
| [ADR-007](adr/ADR-007-dual-mode-integration.md) | Dual-mode ecosystem integration | Superseded by ADR-012, ADR-013 |
| [ADR-008](adr/ADR-008-explicit-proxy-registration.md) | Explicit proxy, alias registration and generated decorators | Accepted (revised) |
| [ADR-009](adr/ADR-009-span-status-enum.md) | SpanStatus enum and OTel status semantics | Accepted |
| [ADR-010](adr/ADR-010-export-correctness.md) | Epoch timestamps and exposition formats | Accepted |
| [ADR-011](adr/ADR-011-span-data-as-properties.md) | Span data as PHP 8.4 properties | Accepted |
| [ADR-012](adr/ADR-012-contract-2-11-alignment.md) | Alignment with kariricode/contract 2.11 | Accepted, amended by ADR-021 |
| [ADR-013](adr/ADR-013-resilience-and-transport-ports.md) | Resilience and transport ports with built-in fallbacks | Accepted, amended by ADR-023 |
| [ADR-014](adr/ADR-014-psr-interoperability.md) | PSR-3, PSR-7/15, PSR-20 and Random\Randomizer | Accepted, amended by ADR-024 |
| [ADR-015](adr/ADR-015-quality-gates-and-supply-chain.md) | Quality gates and supply chain for Spec V4.3.3 | Accepted, superseded in part by ADR-020 |
| [ADR-016](adr/ADR-016-parameter-objects-and-typed-snapshot.md) | Parameter objects, typed metric snapshot, property-based tests | Accepted |
| [ADR-017](adr/ADR-017-telemetry-integrity.md) | Signed queue payloads and mandatory redaction | Accepted |
| [ADR-018](adr/ADR-018-security-events.md) | Security events in the OWASP Logging Vocabulary | Accepted |
| [ADR-019](adr/ADR-019-profiles-signal-deferred.md) | Profiles signal waits for OpenTelemetry Profiles to leave alpha | Accepted |
| [ADR-020](adr/ADR-020-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit, with the root configs | Accepted |
| [ADR-021](adr/ADR-021-exceptions-and-the-ob-code-block.md) | Exceptions on the kariricode/exception bases, codes in ObCode | Accepted, amended by ADR-022 and ADR-024 |
| [ADR-022](adr/ADR-022-specification-4.8.1-failures-names-and-a-lane-that-reads.md) | Specification 4.8.1: one rule per named constructor, typed failure data, imposed names, a lane that reads | Accepted, amended by ADR-024 |
| [ADR-023](adr/ADR-023-bridges-to-the-logging-and-transport-of-the-application.md) | Bridges to the logging and the transport of the application: PSR-3, W3C traceparent, gauge callbacks, PSR-18 | Accepted |
| [ADR-024](adr/ADR-024-names-of-the-domain-and-one-class-per-failure.md) | Names of the domain (no Psr prefix, no Impl suffix), one class per failure, what 5.1.0 deprecated goes | Accepted |
| [ADR-025](adr/ADR-025-one-redaction-for-logs-and-spans.md) | One redaction for logs and spans, by name and by shape | Accepted |
| [ADR-026](adr/ADR-026-a-name-made-of-parts-stands-for-one-thing.md) | A name made of parts stands for one thing | Accepted |

## Specification

- [SPEC-001](spec/SPEC-001-observability.md) — component specification (contracts, context, configuration, error codes, verification)

## Security

- [ASVS 5.0 Level 2 — V16 map](security/ASVS-5.0-V16-MAP.md) — what this package provides for each logging and error-handling requirement

## Quality

- [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) — gate results of 7.1.0 against Specification 4.11.0
- [QD-V480 compliance](quality/QD-V480-COMPLIANCE.md) — quality record against Specification 4.8.1
- [QD-V460 compliance](quality/QD-V460-COMPLIANCE.md) — quality record against Specification 4.6
- [QD-V433 compliance](quality/QD-V433-COMPLIANCE.md) — gates and rules of Spec V4.3.3, measured
- [REVIEW-003](quality/REVIEW-003-v433-alignment.md) — V4.3.3 and contract 2.11 alignment (the last review)
- [REVIEW-002](quality/REVIEW-002-verified-review.md) — verified review (superseded)
- [REVIEW-001](quality/REVIEW-001-deep-review.md) — static review (superseded)

Entry point: `ObservabilityFacade` via `ObservabilityServiceProvider`. Changes: [CHANGELOG](../CHANGELOG.md).
