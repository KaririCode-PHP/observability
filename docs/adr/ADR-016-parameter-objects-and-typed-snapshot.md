# ADR-016: Parameter objects, a typed metric snapshot and property-based tests

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

After the contract alignment (ADR-012 to ADR-015), the complexity gate still listed 14 methods over the Spec V4.3.3 §13 budgets:

- **Parameters:**
  - `InstrumentedCallable::__construct` (17), `TracerImpl::__construct` (8), `SpanImpl::__construct` (6);
  - `ObservabilityEventPublisher::onSpanEnded` (7) and `::onSpanStarted` (5);
  - `PrometheusExporter::emitHeader` (5).
- **Cyclomatic or cognitive complexity:**
  - `ServiceInstrumentor::buildCallable` (21), `PrometheusExporter::render` (18/19), `B3Propagator::extract` (16);
  - `DecoratorSourceGenerator::renderMethod` and `::renderType` (12 each);
  - the provider's `boot`, `exporterFactory` and `loggerFactory` (11–12).

Three other gaps were open:

- **§18:** `MetricCollector::collect()` returned an array shape.
- **§19.2:** `InstrumentedCallable` and two processor-pipeline decorators read `hrtime()` directly.
- **§19:** there were no property-based tests.

## Decision

1. **Parameter objects:**
   - `Core\Telemetry` (tracer, metrics, logger, clock) is what an instrumented call reports to.
   - `Configuration\TracerOptions` (batch size, sampler, span limits, resource, ID generator) carries what shapes a tracer. Its collaborators — exporter, context storage, clock — stay arguments.
   - `Tracing\SpanOptions` (limits, clock, end callback) is built once per tracer. A span copies its values, so ended spans still serialize.
2. **Instrumented calls.** `InstrumentedCallable(Closure, MethodMetadata, Telemetry)` reads the attributes themselves: a pillar runs only when its attribute is present and its service is set. `ServiceInstrumentor::buildCallable()` shrinks to one line.
3. **Events from spans.** `ObservabilityEventPublisher::onSpanStarted(Span)` and `onSpanEnded(SpanImpl)` build the events from the span instead of seven loose values.
4. **Extraction** where one method did several things:
   - `PrometheusExporter` writes through `ExpositionWriter` (families, headers once, `# EOF`);
   - B3 has one method per header form;
   - the decorator generator separates parameters, call expression and named types;
   - the provider separates the breaker, the structured logger, the rate limiter and instrumentation.
5. **Typed snapshot.** `MetricCollector::collect()` returns `MetricSnapshot` (`$counters`, `$gauges`, `$histograms`). The snapshot holds clones, so a scrape renders consistent values while requests keep recording.
6. **Time.** The pipeline decorators take a `Clock`; `ObservabilityProcessor::decorate()` takes a `Telemetry`.
7. **Property-based tests** — `tests/Unit/Property`, nine properties, 200 seeded runs each:
   - W3C and B3 round trips;
   - extraction never throwing on untrusted headers;
   - ratio sampling deterministic and monotonic in the ratio;
   - redaction idempotent;
   - label values surviving Prometheus escaping;
   - backoff inside its jitter band;
   - the active span always the last one still open;
   - any one-byte change to a signed envelope rejected.

   They need no library: failures name the seed, which replays the input; there is no shrinking.

## Consequences

- The complexity baseline is empty; any new breach fails `composer complexity`.
- **Breaking constructor and method shapes for 4.0.0:**
  - `TracerImpl($exporter, ?TracerOptions, ?ContextStorage, ?Clock)`;
  - `SpanImpl($context, $name, $kind, ?SpanOptions)`;
  - `InstrumentedCallable(Closure, MethodMetadata, Telemetry)`;
  - `ServiceInstrumentor(..., Clock)`;
  - `ObservabilityProcessor::decorate(Telemetry, Processor, ?string)`;
  - the event publisher's span methods;
  - `collect()->counters` instead of `collect()['counters']`.
- **Snapshot cost:** each scrape clones every series. That is cheap next to rendering, and it makes values consistent.
- `MetricRegistry`, `StructuredLogger` and the provider still exceed the soft budget of ten public methods. The tool reports them as warnings, as §13 allows.

## References

- Spec V4.3.3 §13, §18, §19, §19.2.
- M. Fowler, "Introduce Parameter Object", *Refactoring*, 2nd ed., 2018.
- K. Claessen and J. Hughes, "QuickCheck: A Lightweight Tool for Random Testing of Haskell Programs", ICFP 2000.
