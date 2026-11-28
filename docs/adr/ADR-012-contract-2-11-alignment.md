# ADR-012: Alignment with kariricode/contract 2.11

**Status:** Accepted; amended by ADR-021 (the exceptions moved onto the kariricode/exception bases)
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>
**Supersedes:** ADR-007 (duck-typed integration), for the container, context and configuration parts

## Context

The audit against Spec V4.3.3 and kariricode/contract 2.9–2.11 (REVIEW-003) found:

- request context in six static properties (`StaticContextStorage`, `ContextPropagation`) and the tracer's span stack in a field of a shared object — §12 forbids both, because one process serves concurrent requests under Swoole, RoadRunner or a fiber scheduler;
- a local `Contract\ContextStorage` duplicating the ecosystem's, which contract 2.11 SPEC §8.5 asks Observability to replace;
- exceptions with no contract family, so the edge could not map them, and four codes (8250–8253) outside the registry block 8200–8249;
- messages echoing rejected values (trace IDs, stream URIs, metric values), against E-047;
- the container and the configurator reached through `method_exists()`.

## Decision

1. **Context.** Trace context lives in `KaririCode\Contract\Context\ContextStorage`:
   - `ActiveSpans` (immutable stack, innermost last) is written by the tracer on every start and end;
   - `SpanContext` holds a remote parent restored by a propagator;
   - `RequestId` is written by `RequestIdMiddleware`.

   `CurrentContext::of()` reads "active span, else remote parent" for log enrichment and propagation. `ContextCarrier` captures and restores it with method names matching Queue ADR-016. `FiberContextStorage` is the default implementation (`WeakMap` per fiber); a storage already bound in the container — the runtime's — is used instead. The local contract, `StaticContextStorage`, `ContextPropagation` and the baggage API are removed.
2. **Parents.** `Tracer::startSpan()` and `Observability::startSpan()` accept `Span|SpanContext|null`, so middleware passes the extracted remote parent directly and never writes request state.
3. **Exceptions.** `ObservabilityException` becomes an abstract base implementing `ExceptionInterface`. Seven final classes each implement exactly one family:

   | Class | Family |
   |---|---|
   | `InvalidTraceContextException` | Validation |
   | `InvalidMetricException` | Validation |
   | `ConfigurationException` | Configuration |
   | `ServiceResolutionException` | ContainerFailure |
   | `ExportException` | Runtime |
   | `LogHandlerException` | Runtime |
   | `ContextSlotException` | Runtime |

   Codes stay inside 8200–8249:
   - moved: 8250→8204, 8251→8241, 8252→8205, 8253→8206;
   - new: 8207–8209 and 8242;
   - retired, never reused: 8202, 8211–8213, 8222, 8240 — their factories were never thrown or lost their purpose.

   Messages never carry the rejected value.
4. **Container.** `ObservabilityServiceProvider` implements `DI\ServiceProvider`:
   - `register(BindableContainer)` binds singletons and never resolves;
   - it keeps an existing `ContextStorage` or PSR-3 binding;
   - `boot()` registers optional instrumentation and logs a warning instead of throwing when that fails.
5. **Configuration.** `ObservabilityConfigProvider` implements `Configuration\ConfigProvider` (namespace `observability`, defaults, schema). `fromConfigReader(\Closure)` replaces `fromConfigurator(object)`, so reading values needs no duck typing.

## Consequences

- Concurrent requests on one process keep their own parents. This is tested with two interleaved fibers sharing one tracer.
- **Cost:** a sampled span start + end costs about 5.2–5.3 µs (5.19 and 5.31 in two runs; 4.11 in a later, less loaded run) instead of 3.58 µs — about 5× a counter increment in the same run, against 3.5× before on the reference host (SPEC-001 §15). The difference is the storage reads and writes and the immutable stack; an immutable value is kept because runtimes that copy context into child coroutines would otherwise share one mutable stack.
- Spans must end in the fiber that started them; ending elsewhere leaves the span on the other fiber's stack.
- Breaking for 4.0.0 (not yet released); the CHANGELOG lists every rename.
- **External blocker:** contract 2.9–2.11 types exist only in the contract's working tree, not on Packagist. The suite runs against a stub copied from the contract SPEC signatures, so the lock file and CI wait for the 2.11 release.

## Alternatives considered

- **Keep the local ContextStorage and adapt it to the contract** — rejected: two contracts for one concept, and contract 2.11 asks for the opposite.
- **A mutable stack object per context** — rejected: about 1 µs cheaper per span, but unsafe when a runtime shallow-copies context into child coroutines.

## References

- Spec V4.3.3 §12, §26, E-047.
- kariricode/contract 2.11 SPEC §8.5.
- Queue ADR-016.
- OpenTelemetry Context specification (immutable context).
