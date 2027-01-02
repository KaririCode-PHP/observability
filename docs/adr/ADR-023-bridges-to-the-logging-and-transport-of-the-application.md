# ADR-023: Bridges to the Logging and the Transport of the Application

**Status:** Accepted; amends ADR-013 (the ports stay optional, the built-in fallbacks stay)
**Date:** 2026-12-17
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

KaririCode Specification §31 resolves every coupling between components
through `kariricode/contract`, so this package never requires another
component; ADR-007 and ADR-013 meet circuit breakers, rate limiters,
retries, configuration, containers and queues through ports, each with a
built-in fallback. Logging and transport had no such meeting point:

- The logs pillar writes through handlers of its own (`StreamHandler`,
  `FileHandler`, `JsonFormatter`), while `kariricode/logging` already gives
  the application channels, three formatters, rotating files, socket and
  stdout sinks, redaction by attribute, samplers and a fallback handler.
  The provider kept an application's `LoggerInterface` bound, but its own
  logs still went to a stream.
- `kariricode/logging` stamps entries with a trace through its
  `TraceContextProcessor`, which waits for a provider of the current
  trace; this package knows the active span and gave it to no one.
- `kariricode/logging`'s `ObservabilityBridge` measures a handler and
  returns `HandlerMetrics`, a figure nothing here could read at the time
  of an export.
- `OtlpJsonExporter` sent through its own PHP-stream request, so it could
  not use the HTTP client the application configures (TLS, proxy, retries,
  tracing) and its payload could not be checked without a network.

OpenTelemetry takes the same position for logs: its Logs API exists for
appenders that bridge existing logging libraries to the log data model,
and each language library should include an appender for at least one
popular logging library.

## Decision

Four bridges, each typed against a PSR interface, a W3C string or a
closure, never against another component (§31):

1. **`Integration\ApplicationLogHandler`.** A `LogHandler` that hands each entry
   to a PSR-3 logger, with `trace_id` and `span_id` in the context (the
   names OpenTelemetry gives the trace context in log formats other than
   OTLP) unless `includeTraceFields` is false. `logging.application_logger = true` makes the provider write through
   the `LoggerInterface` the application bound before `register()`; with
   none, the setup fails with 8208 (`applicationLoggerMissing()`), since a silent
   fallback to stderr would hide where the logs went. The stock handlers
   stay as the standalone mode.
2. **`Integration\CurrentTraceparent`.** Answers the W3C `traceparent` of
   the active span, or null. The provider binds it; `kariricode/logging`'s
   `TraceContextProcessor` takes
   `static fn() => ($header = $traceparent()) === null ? null : TraceContext::fromTraceparent($header)`.
3. **`Integration\ObservableGauges`.** A `MetricCollector` decorator that
   reads gauges from callbacks on every `collect()`, as OpenTelemetry's
   asynchronous gauges do; a callback that throws is skipped and counted in
   `$skippedReads`, so one broken figure never stops an export.
4. **The transport port of `OtlpJsonExporter`.** `withTransport()` returns
   a copy that sends through a
   `\Closure(string, string, array<string, string>, int): bool` (endpoint,
   payload, headers, timeout in milliseconds; true when the backend took
   the payload), as ADR-013 does where one call is the whole protocol. A
   wither keeps the constructor within its budget of four parameters and
   the 5.1 signature as it was.
   `Integration\HttpClientTransport` adapts a PSR-18 client and PSR-17
   factories to it; only a 2xx answer counts, and a client exception is a
   failed delivery. Without the closure, the PHP-stream transport stays.

`composer.json` suggests `kariricode/logging` and `psr/http-client`;
The tests take the PSR-18 interfaces from `kariricode/http` 6.2 or later, 7.0 included, whose `HttpClient` implements them.

## Consequences

- An application that uses `kariricode/logging` sees one log stream: this
  package's entries go through its channels, and its own entries carry the
  trace of the request.
- A logging pipeline's delivery figures reach Prometheus and OTLP at each
  scrape or export.
- The OTLP payload is now tested through the port, without a network.
- Nothing changes for an application that sets none of them: the bridges
  are new classes, a new method and a new option (§32.3).
- The three logging abstractions of the ecosystem stay apart: this
  package's `Contract\Logger`, `kariricode/logging`'s handlers and
  `kariricode/contract`'s `Logging` interfaces, which neither implements.
  Converging on the contract is a separate decision for the three
  packages.

## Alternatives Considered

1. **Require `kariricode/logging`** — rejected: §31 couples components
   through `kariricode/contract` only, and the package must work
   standalone (ADR-001, ADR-007).
2. **Encode OTLP/JSON through `kariricode/serializer`** — rejected: the
   mapping has rules of its own (hex ids, 64-bit integers as strings, enum
   codes), and a generic serializer would add a coupling without removing
   any of them.
3. **Fall back to stderr when `logging.application_logger` finds no logger** —
   rejected: the logs would leave by a path nobody configured.
4. **Require `psr/http-client`** — rejected: most applications keep the
   stream transport; the adapter loads only when an application uses it.

## ARFA 1.3

- **P4 (Protocol Agnosticism)**: the bridges meet other components through
  PSR-3, PSR-18 and W3C Trace Context.
- **P5 (Continuous Observability)**: the application's logs carry the
  trace, and the logging pipeline's own figures become metrics.

## References

- KaririCode Specification §31, §32.3
- OpenTelemetry Logs Bridge API (https://opentelemetry.io/docs/specs/otel/logs/bridge-api/)
  and Supplementary Guidelines, "How to Create a Log4J Log Appender"
  (https://opentelemetry.io/docs/specs/otel/logs/supplementary-guidelines/)
- OpenTelemetry, Trace Context in non-OTLP Log Formats (https://opentelemetry.io/docs/specs/otel/compatibility/logging_trace_context/)
- OpenTelemetry Metrics API, Asynchronous Gauge (https://opentelemetry.io/docs/specs/otel/metrics/api/#asynchronous-gauge)
- W3C Trace Context, section 3.2 (https://www.w3.org/TR/trace-context/#traceparent-header)
- PSR-3, PSR-17, PSR-18
- kariricode/logging ADR-007 (bridges on contracts)
- ADR-001, ADR-002, ADR-007, ADR-013
