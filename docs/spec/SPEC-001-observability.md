# SPEC-001: KaririCode\Observability

**Status:** Describes the released 7.x; the figures of §15 carry their own dates
**Revision:** 2026-10-01 — aligned with Spec V4.3.3 and kariricode/contract 2.11 (REVIEW-003)
**Standards:** ARFA 1.3 (Level 1) · ASVS 5.0 (Level 2, declared) · KaririCode Specification 4.11.0 · PHP 8.4

## 1. Scope

Three-pillar observability — traces, metrics, structured logs — for KaririCode applications.

**Runtime dependencies:** ext-mbstring, `kariricode/contract ^2.11`, `kariricode/exception ^3.0` and the PSR-3, PSR-7, PSR-15 and PSR-20 interfaces.

**Integration:** ecosystem packages plug in through contract ports, a local port or typed closures. All are optional, and each has a built-in fallback (ADR-012, ADR-013).

**Out of scope:**
- OTLP/gRPC, protobuf encoding, log export over OTLP, metric push export, tail sampling;
- the profiles signal of E-038, which is an open item needing its own ADR.

## 2. Architecture

```
Application ──► ObservabilityFacade (Contract\Observability) — fail-open
                  ├── Logger ─► processors ─► handlers          (LoggerAdapter: PSR-3 view)
                  ├── MetricCollector (MetricRegistry) ─► PrometheusExporter (pull)
                  └── Tracer (Core\Tracing\Tracer)
                        │   ActiveSpans / SpanContext / RequestId ─► ContextStorage (contract 2.11)
                        └── BatchExporter ─[RetryPolicy]─► [CircuitBreakingExporter ─[CircuitBreaker]─►] exporter
                                exporter = tracing.exporter | OtlpJsonExporter(tracing.otlp_endpoint) | NullExporter
```

The facade never throws into application code: every pillar call is wrapped. Request state lives only in the `ContextStorage`, never in services (§5).

## 3. Contracts

### 3.1 From kariricode/contract

| Type | Since | Used by |
|---|---|---|
| `Context\ContextStorage` | 2.11 | tracer, enrichment, request-ID middleware, `ContextCarrier`, provider |
| `DI\BindableContainer`, `DI\ServiceProvider` | 2.11 | `ObservabilityServiceProvider`, `ClassDiscoveryScanner` |
| `Exception\ExceptionInterface` + `Validation`, `Configuration`, `ContainerFailure`, `Runtime` | 2.11 | every exception (§13) |
| `Configuration\ConfigProvider` | 2.9 | `ObservabilityConfigProvider` |
| `Resilience\CircuitBreaker`, `CallNotPermittedException` | 2.9 | `CircuitBreakingExporter` |
| `Resilience\RateLimiter`, `RateLimitDecision`, `RetryPolicy` | 2.10 | `RateLimitedLogger`, batch exporters, `ExponentialBackoffPolicy` |
| `Processor\Processor` | 2.8 | processor-pipeline decorators |

From kariricode/exception (^3.0): the family bases `ValidationException`, `ConfigurationException`, `RuntimeException` and `ContainerException`, which every exception extends, and `ErrorCode` with `CodeBlock`, which `ObCode` implements (§13, ADR-021).

### 3.2 From PHP-FIG

| Type | Used by |
|---|---|
| `Psr\Log\LoggerInterface` | `LoggerAdapter`; `ApplicationLogHandler` writes to one (ADR-023) |
| `Psr\Http\Client\ClientInterface`, `Psr\Http\Message\RequestFactoryInterface`, `StreamFactoryInterface` | `HttpClientTransport`, when the application installs `psr/http-client` (ADR-023) |
| `Psr\Http\Message\*`, `Psr\Http\Server\MiddlewareInterface` | `TracingMiddleware`, `MetricsMiddleware`, `RequestIdMiddleware` |
| `Psr\Clock\ClockInterface` | extended by `Contract\Clock` |

### 3.3 Local contracts

| Contract | Purpose |
|---|---|
| `Clock` | PSR-20 clock plus `nanotime()` (epoch nanoseconds, monotonic) |
| `Core\Exporter` | export pipeline for logs, metrics and spans |
| `Core\HealthCheck` | single probe returning a `HealthResult` |
| `LogHandler`, `LogProcessor` | log output and transformation |
| `Logger` | structured logger keyed by `LogLevel` |
| `MetricCollector` | counters, gauges, histograms; `collect()` returns a `MetricSnapshot` of clones |
| `Observability` | facade over the three pillars |
| `Propagator` | inject/extract trace context across process boundaries |
| `Sampler` | sampling decision for a trace |
| `Span`, `Tracer` | span lifecycle and creation |
| `TelemetryQueue` | transport between recording process and export worker (ADR-013) |

`Span` exposes identity as interface properties (`$traceId`, `$spanId`, `$parentSpanId`, `$name`, `$kind`, `$spanContext`). Behaviour stays in methods: `setStatus(SpanStatus)`, `end()`, `isRecording()` (ADR-009, ADR-011).

## 4. Type Taxonomy (E-008)

| Category | Rule | Types |
|---|---|---|
| Value Object | `final readonly`, validated in the constructor | `SpanContext`, `ActiveSpans`, `TraceId`, `RequestId`, `Resource`, `LogEntry`, `MetricPoint`, `SamplingResult`, `MetricDescriptor`, `Exemplar`, `HealthResult`, `HealthReport`, `MethodMetadata`, `GeneratedDecorator`, `SpanLimits`, `MetricView`, `LogRate`, `BreakerThresholds`, `QueueWorkerOptions`, `TracerOptions`, `SpanOptions`, `Telemetry`, `MetricSnapshot` |
| Attribute | `final readonly`, declarative only | `Traced`, `Metered`, `Logged`, `Observable` |
| Event (message DPO) | `final readonly`, public promoted properties | `SpanStartedEvent`, `SpanEndedEvent`, `MetricRecordedEvent`, `ExportCompletedEvent` |
| Entity | `final`, identity + lifecycle | `Span` (ends once, then frozen) |
| Accumulator | `final`, mutable aggregate | `Counter`, `Gauge`, `Histogram`, `MetricRegistry`, `ExpositionWriter` (one per render) |
| Service | `final`, collaborators injected | tracer, loggers, exporters, samplers, propagators, middleware, integrations, `QueueWorker`, `ContextCarrier`, `IdGenerator`, `ExportRetrier`, `ExponentialBackoffPolicy`, `PayloadSigner`, `FiberContextStorage`, provider |
| Enum | pure | `SpanKind`, `SpanStatus`, `LogLevel`, `MetricType`, `CircuitState`, `HealthStatus`, `SamplingDecision` |

### 4.1 Serialization policy (E-001, E-004)

There is no `jsonSerialize()`, `toArray()` or `fromArray()`; wire formats belong to exporters. `QueueExporter` uses native `serialize()` only between processes of one deployment. `QueueWorker` restores the payloads with `allowed_classes` (ADR-006, ADR-013).

### 4.2 Enum policy (E-003)

All enums are pure. External codes (OTLP status, OTLP span kind, severity numbers) are mapped inside exporters.

### 4.3 Hooks policy (E-002, E-007, E-040)

Property hooks appear only on mutable classes, and only as side-effect-free `get` hooks:

| Class | Property | Kind |
|---|---|---|
| `CircuitBreakingExporter` | `?CircuitState $state` | virtual `get`; null when a contract breaker decides, since `isOpen()` may do I/O |
| `CircuitBreakingExporter` | `int $consecutiveFailures` | `public private(set)` |
| `QueueExporter` | `int $pendingCount` | virtual `get` |
| `RateLimitedLogger` | `int $droppedCount` | `public private(set)` |
| `Span`, `NoopSpan` | `$traceId`, `$spanId`, `$parentSpanId` | virtual `get` (from `$spanContext`) |
| `Span` | `$status`, `$statusDescription`, `$attributes`, `$events`, `$endNano` | `public private(set)` |

No readonly class declares hooks.

## 5. Tracing

- **IDs:** 128-bit trace, 64-bit span, lowercase hex, drawn by `IdGenerator` from an injected `Random\Randomizer`. All-zero draws are repeated; all-zero input is rejected (8200/8201).
- **Parent resolution:**
  1. the explicit parent (`Span` or `SpanContext`);
  2. the innermost span of `ActiveSpans` in the `ContextStorage`;
  3. a `SpanContext` a propagator stored there.

  None of these → a new trace.
- **Construction:** `Tracer($exporter, ?TracerOptions, ?ContextStorage, ?Clock)` (`Core\Tracing\Tracer`, which implements the `Contract\Tracer` interface). The tracer builds one `SpanOptions` (limits, clock, end callback) and hands it to every span (ADR-016).
- **Execution context (§12):**
  - the tracer keeps no request state; each start and end stores a new immutable `ActiveSpans` in the current context;
  - `FiberContextStorage` is the default (one slot map per fiber, `WeakMap`); a runtime's storage bound in the container wins;
  - spans end in the fiber that started them.
- **Propagation:** W3C `traceparent`/`tracestate` (default) and B3. `ContextCarrier::capture()` turns `CurrentContext` (active span, else remote parent) into headers; `restore()` stores the parent found in untrusted headers, ignoring what it cannot parse.
- **Sampling:** `ParentBasedSampler(root)`, where root is `AlwaysOnSampler` or `TraceIdRatioSampler(sample_rate)`. Unsampled spans are `NoopSpan`s with valid IDs.
- **Status (ADR-009):**
  - Unset is ignored, Ok is final, a description is kept only for Error, nothing changes after `end()`;
  - HTTP server spans become Error only for 5xx;
  - the description holds the exception class, never its message.
- **Limits (`SpanLimits`):** attributes 128, events 128, strings cut at 1024 characters (multibyte-safe). `maxLinks` has no effect: spans record no links.

## 6. Metrics

- **Instruments:** Counter (monotonic; a negative increment → 8221), Gauge, and Histogram (explicit buckets, per-bucket exemplars).
- **Names:** must match `[a-zA-Z_:][a-zA-Z0-9_:.]*` (8220); dots are allowed internally and sanitized at exposition.
- **Labels:** sorted before storage. The documented type of a value is text; a number, a boolean, null or a `Stringable` is kept as the text PHP gives it, so that one value cannot empty a scrape. Cardinality has no hard per-metric limit: `MetricView` allow-lists label keys; its other fields have no effect (§14).
- **Collection:** `collect()` returns a `MetricSnapshot` of clones, so a scrape renders consistent values while requests keep recording.
- **HTTP labels:** method plus the matched route from the request attribute, never the raw path; unmatched requests are labelled `unmatched`, and a method outside RFC 9110, PATCH and QUERY is labelled `_OTHER`.

## 7. Logging

**`Logger`** has processors and handlers:
- processors: `ContextEnrichmentProcessor`, `RedactionProcessor`, `FingerprintProcessor`, `SamplingProcessor`;
- handlers: `StreamHandler`, `FileHandler`, `NullHandler`, and `ApplicationLogHandler`, which hands each entry to a PSR-3 logger with `trace_id` and `span_id` in the context (ADR-023).

Entries are stamped by the injected `Clock`. Redaction is on by default, and the provider refuses to switch it off when `environment` is `production` (8215, ADR-017).

**Limits of redaction.** `RedactionPass` reads each object of an entry once and writes at most 10,000 items, arrays and objects at every level together:
- `[ITEM_LIMIT]` marks the cut, `[DEPTH_LIMIT]` what is nested deeper than 32 levels;
- `[CIRCULAR <class>]` stands for an object found again below itself;
- `[UNREADABLE <class>]` stands for an object that throws while it is read;
- `[REDACTION_FAILED]` replaces a whole text that a pattern cannot search.

**A processor that throws** does not reach the code that logs. The entry goes on without its message and context, with the names of the processor and of the exception class.

**Enrichment** adds:
- hostname and PID;
- trace and span IDs from `CurrentContext`;
- `request_id` from the `RequestId` slot.

`RequestIdMiddleware` keeps a client ID only when it matches `[A-Za-z0-9._-]{1,128}`.

**Rate limiting.** `RateLimitedLogger` asks a contract `RateLimiter` (key `observability.log`) or applies a token bucket (`LogRate`). Error and above always pass, and a failing limiter lets lines through.

**JSON form of a context.** `JsonFormatter` writes every context. An exception is an object with its public properties, `class`, `message`, `code`, `file`, `line`, `trace` (at most 50 calls, without arguments) and `previous`; its text and properties are masked with the built-in rule and the patterns given to the formatter. An object is a JSON object whatever its keys are; `SplFixedArray` is a list. A resource, a number that is not finite, an enum without a value, an object that refers back to itself and one that cannot be read are named (ADR-025).

**Buffered export.** `BufferedLogger` logs at once and exports in batches the entry that the wrapped logger wrote, after its processors; a dropped entry is not exported. A batch whose export fails is dropped without an exception (ADR-003). The copy for a `Logger` of the application is redacted with the rule of `RedactionProcessor`. The buffer holds data and no object of the caller (ADR-025).

**Security events** (ADR-018). `SecurityEventRecorder` writes OWASP Logging Vocabulary events (`authn_login_fail:joebob1`) to a `security` channel that accepts Info and above and is never rate limited, and counts them in `security_events_total{event}`. With a recorder configured, `RequestIdMiddleware` reports a replaced header and `QueueWorker` a failed signature check.

**PSR-3.** `LoggerAdapter` exposes the logger as `Psr\Log\LoggerInterface`:
- RFC 5424 level names;
- `Psr\Log\InvalidArgumentException` for any other level.

## 8. Export

| Exporter | Transport | Notes |
|---|---|---|
| `OtlpJsonExporter` | OTLP/HTTP JSON | success = final status line 2xx, redirects included; epoch timestamps; `withTransport()` takes a closure, such as `HttpClientTransport`, in place of the PHP-stream request (ADR-023) |
| `JsonExporter` | NDJSON stream | spans, and log entries as `JsonFormatter` writes them; stdout, file or any stream URI; any other item without a JSON form leaves a line with `export_error` |
| `PrometheusExporter` | pull | text 0.0.4 by default; `openMetrics: true` for exemplars, `# UNIT`, `# EOF` |
| `BatchExporter` | decorator | batching; `RetryPolicy`, default `ExponentialBackoffPolicy` (2 retries, 10 ms base, ±25 %) |
| `AsyncBatchExporter` | decorator | as above with 3 retries, 100 ms base; counts dropped batches; blocking despite its name |
| `CircuitBreakingExporter` | decorator | contract `CircuitBreaker`, or built-in `BreakerThresholds` (ADR-005, ADR-013) |
| `QueueExporter` + `QueueWorker` | decorator + worker | `TelemetryQueue` transport; optional HMAC-SHA-256 signing with `PayloadSigner`, verified before `unserialize()` (ADR-006, ADR-013, ADR-017) |
| `NullExporter` | — | default when nothing is configured |

`ExportRetrier` turns a `false` return into `ExportFailedException` (8210) for the policy. `$attempt` counts the failed calls so far (contract 2.10).

`Tracer::flush()` force-flushes the chain. The provider's shutdown function calls `Observability::shutdown()` and then `Exporter::shutdown()` (ADR-003). No signal handlers are installed.

## 9. Provider

`ObservabilityServiceProvider` implements contract `DI\ServiceProvider`:

- **`register(BindableContainer)`** binds twelve singleton definitions and never resolves:
  - `Clock`, `ContextStorage`, `Resource`, `Sampler`, `MetricCollector`, `Exporter`, `Tracer`;
  - `Logger`, `LoggerInterface`, `Propagator`, `Observability`, `SecurityEventRecorder`.

  A `ContextStorage` or `LoggerInterface` already bound is kept.
- **`boot()`** builds the facade and binds instrumentation proxies and decorators. Before `register()` it throws `ProviderNotRegisteredException` (8207). A failing instrumentation step is logged as a warning, and boot continues.

| Key | Type | Default |
|---|---|---|
| `service_name` / `service_version` / `environment` | string | `unknown` / `0.0.0` / `production` |
| `logging.level` · `logging.channel` · `logging.redaction` | string · string · bool | `Debug` · `app` · `true` (cannot be `false` in production: 8215) |
| `logging.stream` | string | `php://stderr` (any PHP stream URI or file path) |
| `logging.application_logger` | bool | `false`; `true` writes through the `LoggerInterface` the application bound before `register()` (`ApplicationLogHandler`), and with none bound the logger fails with 8208 (ADR-023) |
| `logging.rate_limit` · `logging.rate_limiter` | float · `RateLimiter` | off |
| `tracing.enabled` | bool | `true` (false → `AlwaysOffSampler`, no exporter) |
| `tracing.sample_rate` · `tracing.batch_size` | float · int | `1.0` · `512` |
| `tracing.max_attributes` · `tracing.max_events` | int | `128` · `128` |
| `tracing.exporter` | `Exporter` | — |
| `tracing.otlp_endpoint` · `otlp_headers` · `otlp_timeout_ms` | string · array · int | — · `[]` · `10000` |
| `tracing.circuit_breaker` · `cb_threshold` · `cb_cooldown` | bool\|`CircuitBreaker` · int · int | `false` · `5` · `30` |
| `tracing.retry_policy` | `RetryPolicy` | `ExponentialBackoffPolicy` |
| `metrics.buckets` | list\<float\> | registry defaults, also for an empty list |
| `instrumentation.classes` | list\<class-string\> | `[]` |
| `instrumentation.scan_dirs` · `instrumentation.discovery` | list\<string\> · `\Closure(class-string, list<string>): mixed` | — |
| `instrumentation.decorate` · `instrumentation.cache_dir` | array\<interface, implementation\> · string | — |

The shape is the `ProviderConfig` PHPStan type.

**Configurator integration** has two halves:
- `ObservabilityConfigProvider` declares the scalar defaults and their types to the configurator (contract `ConfigProvider`);
- `fromConfigReader(\Closure)` reads `observability.*` back: a missing key takes its default, a value of the wrong type throws (8208), and a failure of the reader passes through.

## 10. Instrumentation

**Calls:** `InstrumentedCallable(Closure, MethodMetadata, Telemetry)` runs a pillar only when its attribute is present and its service is set; durations come from `Telemetry`'s clock (ADR-016).

**Attributes:** `#[Traced]`, `#[Metered]`, `#[Logged]`, `#[Observable]` on public instance methods (ADR-004). Metric names are `{name}_total`, `{name}_errors_total` and `{name}_duration_ms`.

**Proxy.** `ObservabilityProxy` is explicit and not type-compatible. `boot()` binds it under `observability.instrumented.{FQCN}`.

**Generated decorator.** `DecoratorFactory` generates a `final` class implementing the interface:
- signatures are copied from the implementation;
- the file is content-hashed, written once and loaded with `require_once`;
- `instrumentation.decorate` binds it to the interface id (ADR-008).

Unsupported signatures raise 8205; a missing or unwritable cache raises 8206.

## 11. Ecosystem integration

| Package | Port | Without it |
|---|---|---|
| runtime (Swoole, RoadRunner, FrankenPHP) | `ContextStorage` bound in the container | `FiberContextStorage` |
| dependency-injection | `BindableContainer`, `ServiceProvider` | factories called directly |
| circuit-breaker | `CircuitBreaker` in `CircuitBreakingExporter` | built-in breaker |
| rate-limiter | `RateLimiter` in `RateLimitedLogger` | token bucket |
| async-primitives (or any policy) | `RetryPolicy` in the batch exporters | `ExponentialBackoffPolicy` |
| queue | `TelemetryQueue` + `QueueWorker`; `ContextCarrier` for job context (Queue ADR-016) | in-memory buffer |
| class-discovery | finder closure in `ClassDiscoveryScanner` | `instrumentation.classes` |
| configurator | `ConfigProvider` + `fromConfigReader()` / `ConfiguratorBridge` | array config |
| http / router | PSR-15 middleware (route from `_route`); `ObservabilityBridge` hooks | — |
| processor-pipeline | `Processor` decorators | — |
| event-dispatcher | `ObservabilityEventPublisher` (callable), `EventDispatcherBridge` | callable dispatch |
| logging (or any PSR-3 logger) | `ApplicationLogHandler` and `logging.application_logger`; `CurrentTraceparent` (W3C `traceparent`) for its `TraceContextProcessor` (ADR-023) | `StreamHandler` |
| any figure another component keeps | `ObservableGauges`: callbacks read on every `collect()` (ADR-023) | — |
| any PSR-18 client | `HttpClientTransport` for `OtlpJsonExporter::withTransport()` (ADR-023) | PHP-stream transport |

## 12. Health checks

`HealthChecker::run()` returns a `HealthReport`:
- `$status` is `HealthStatus::Healthy` or `Unhealthy`, derived from the checks;
- `$checks` maps each name to a `HealthResult`, with durations measured through the injected `Clock`.

A throwing check, or a callable that returns anything other than a `HealthResult`, counts as Unhealthy. There is no `degraded` state.

## 13. Error codes (registry block 8200–8249)

Every exception extends the kariricode/exception base of its family and keeps a private constructor that fixes its one `ObCode` case (ADR-024): `$e->errorCode` is the case, `getCode()` its integer, and the message starts with `[OB_<code>]`, with control characters escaped (ADR-021). The block and the prefix OB come from CODE-BLOCKS.md of kariricode/exception.

| Code | Class (family) | Named constructors | Meaning |
|---|---|---|---|
| 8200 | `InvalidTraceIdException` (Validation) | `malformed` | trace ID not 32 lowercase hex characters, or all zero |
| 8201 | `InvalidSpanIdException` (Validation) | `malformed` | span ID not 16 lowercase hex characters, or all zero |
| 8203 | `InvalidSamplingRatioException` (Configuration) | `outsideUnitInterval` | ratio outside [0, 1] |
| 8204 | `DiscoveryUnavailableException` (Configuration) | `classFinderMissing` | directory scan without a class finder |
| 8205 | `DecoratorUnsupportedException` (Configuration) | `targetNotAnInterface`, `implementationNotOfInterface`, `implementationAnonymous`, `interfaceHasProperties`, `methodReturnsByReference`, `instrumentedParameterByReference`, `reflectionTypeUnknown`, `staticReturnType`, `parentWithoutParentClass`, `objectDefaultValue`, `decoratorNotOfInterface`, `generatedClassMissing` | a decorator that cannot be generated |
| 8206 | `DecoratorCacheUnwritableException` (Configuration) | `notAWritableDirectory` | the decorator cache cannot be written |
| 8207 | `ProviderNotRegisteredException` (Configuration) | `bootBeforeRegister` | `boot()` before `register()` |
| 8208 | `InvalidSettingException` (Configuration) | `outOfRange`, `wrongType`, `unknownLogLevel`, `applicationLoggerMissing` | a setting of the wrong type read by `fromConfigReader()`; a `logging.level` that names no level; out-of-range `LogRate`, `BreakerThresholds`, `QueueWorkerOptions`, retry policy; `logging.application_logger` without a bound logger |
| 8209 | `ContextSlotException` (Runtime) | `typeMismatch` | value of another type stored in a slot |
| 8210 | `ExportFailedException` (Runtime) | `reportedBy` | export returned false (fed to retry policies and breakers) |
| 8214 | `ExportStreamUnavailableException` (Runtime) | `cannotOpen` | export stream cannot be opened |
| 8215 | `RedactionRequiredException` (Configuration) | `disabledInProduction` | `logging.redaction = false` with `environment = production` |
| 8216 | `InvalidSecurityEventException` (Validation) | `invalidType` | security event type outside `[a-z][a-z0-9_]{0,63}` |
| 8220 | `InvalidMetricNameException` (Validation) | `malformed` | metric name outside `[a-zA-Z_:][a-zA-Z0-9_:.]*` |
| 8221 | `NegativeIncrementException` (Validation) | `onCounter` | negative increment on a counter |
| 8230 | `LogHandlerException` (Runtime) | `failed` | log destination cannot be opened |
| 8241 | `ServiceTargetMissingException` (ContainerFailure) | `noObjectFor` | the container returned no object for an instrumented service |
| 8242 | `UnexpectedServiceTypeException` (ContainerFailure) | `entryOfAnotherType` | a container entry of another type |

**Moved:** 8250→8204, 8251→8241, 8252→8205, 8253→8206.

**Retired and never reused:** 8202, 8211–8213, 8222, 8240.

**Messages** state what failed and what to do next. They never carry the rejected value (E-047). Class names and setting names may appear.

## 14. Conformance and known deviations

**Automated** in `tests/Conformance/ArfaConformanceTest.php` and the exception tests:
- **Errata:** E-001 … E-009, E-040 (no hooks on readonly classes), E-044 (G4 keys), E-047 (messages).
- **Structure:** 72-character section markers, one class-like per file, `strict_types` everywhere, no vague names, no magic property accessors, no string span status.
- **Specification:**
  - no mutable static state (§12) and no duck typing (§31);
  - every exception extends a kariricode/exception base, implements one contract family and passes an `ObCode` case; `ObCode` stays inside 8200–8249, never uses a retired value and matches its CODE-BLOCKS.md row (`CodeBlockRegistryTest`);
  - root quality configuration and `devkit.php` present, the toolchain pinned to exact versions, `composer.lock` committed;
  - every type docblock carries the five comment elements (§17) and every call with three or more arguments names them (§30).

**Documented design choices:**
- The metric accumulators keep query methods (`value()`): their values are aggregates, not plain data.
- `FiberContextStorage` and the export buffers are the only mutable state shared by a process. The storage partitions by fiber; the buffers hold ended spans, not request context.

**Known deviations:**
- no profiles signal (E-038);
- `#[Metered(buckets: …)]` is not applied, and the default histogram buckets are in seconds while the instrumentation records milliseconds;
- MetricView applies only its label filter;
- the stock health checks put the driver's exception message in their result.

## 15. Verification (measured 2026-11-27, PHP 8.4.28, KaririCode Devkit 1.2.2)

| Check | Result |
|---|---|
| PHPUnit 11.5.56 | 468 tests, 8,820 assertions — 0 failures, 0 errors; line coverage 84.78 % (1610/1899), methods 80.24 %, classes 69.37 % with pcov |
| PHPStan 2.3.7 level max, cognitive ≤ 15 (src, tests, tools, benchmarks) | 0 errors |
| Psalm 6.19.1 level 1 (src) | 0 errors (2 written exemptions, QD-V433 §6) |
| PHP-CS-Fixer 3.95.27 (PER-CS 3.0 + PHP 8.4 migration) | 0 of 214 files to fix |
| Complexity gate | 553 methods, 0 breaches, empty baseline |
| Core\Security | no advisories in the runtime or toolchain lock; secret scan clean; `fail-closed` group green |
| Infection 0.35.5 | MSI 83.11 % (2,149 mutants: 1,772 killed, 5 timed out, 9 errors, 363 escaped, 0 not covered), one run over all of `src` |
| Lowest dependencies | the suites pass with kariricode/contract 2.11.0, psr/log 3.0.0 and psr/http-factory 1.1.0 |
| Size | src 131 files / 8,921 lines · tests 79 files / 7,696 lines |

Performance (`benchmarks/run.php`, measured 2026-10-01 on PHP 8.4.23, static CLI build without opcache/JIT, median of five runs):

| Operation                                |     µs/op |
|------------------------------------------|------------|
| span start + end (sampled)               |       4.11 |
| span start + end (dropped by sampler)    |       3.85 |
| span with 5 attributes                   |       4.81 |
| counter increment (2 labels)             |       0.77 |
| histogram observe (2 labels)             |       0.87 |
| log, no processors                       |       0.85 |
| log, enrichment + redaction              |       3.42 |
| direct call (baseline)                   |       0.05 |
| instrumented call (span + 2 metrics)     |       8.94 |

<sub>PHP 8.4.23 | opcache not loaded | JIT off | 100000 iterations × 5 runs (median)</sub>

**Performance targets:**
- "Span creation < 5 µs" is met in this run (4.11 µs) but not in two earlier runs on the same host (5.19 and 5.31 µs), so it has no reliable margin. Absolute figures on this host move by up to a quarter between runs (the same span measured 5.31 µs in an earlier run), so compare within one run: a sampled span now costs about 5× a counter increment (4.11 / 0.77 here, 5.31 / 1.06 before), against 3.5× before per-context span state (3.58 / 1.02). REVIEW-003 measures the parts.
- "< 1 % of request time" depends on the request. Example: 20 spans + 50 metric operations + 20 enriched log lines ≈ 0.19 ms — 0.9 % of a 20 ms request, 0.19 % of a 100 ms one.

All figures are host-specific.
