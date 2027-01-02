# Changelog

All notable changes to `kariricode/observability`. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- `JsonFormatter` takes the patterns of your `RedactionProcessor`, for the text of
  exceptions.

### Changed

- The exporter of a `BufferedLogger` receives the data of the objects in a context and not
  the objects, and what an exception says in place of the exception. This is an exception
  to the compatibility promise, named in the README (ADR-025).
- An `ArrayObject` or `ArrayIterator` with list keys is a JSON object also when something
  in it was masked, as it is when nothing was. 7.1.0 wrote a JSON list then (ADR-025).

### Fixed

- An object that the application changed after the log call and before the export of a
  `BufferedLogger` was exported as changed, without a second redaction.
- An exception in the context of an entry was written as `{}`. `JsonFormatter`, and with it
  `StreamHandler`, `FileHandler` and `JsonExporter`, writes its class, message, code, file,
  line, calls without their arguments, public properties and previous exception, masked.
- A label value that is not a string, against the documented type, made
  `PrometheusExporter::render()` fail with a `TypeError`, and the scrape had no metrics.
  The series keeps it as the text that its key has: `200`, or `1` for true.
- A resource, `INF`, `NAN`, an enum without a value, an object that refers back to itself
  or a `JsonSerializable` that throws kept the whole entry out of a JSON log. Each is
  named in the entry now.

### Documentation

- The README, under *Compatibility*, ADR-002, ADR-014, ADR-025 and the new ADR-026 name what 7.1.0
  refuses, leaves out or names in another way than 7.0.0, as exceptions to the compatibility
  promise: in identifiers, in the labels and keys of metrics, in the redaction and the buffered
  export of log entries, and in `FileHandler::rotate()`.
- SECURITY.md describes the supply chain: why each runtime dependency is needed, how the locks are
  audited, how the SBOM is written and how releases are signed.

### Tests

- The development requirement on `kariricode/http` accepts 7.0 beside 6.x. `HttpClientTransport`
  counts any exception of a PSR-18 client as a failed delivery, so the new family of
  `UnparsableResponseException` (1782) changes nothing for it.

## [7.1.0] - 2026-12-28

### Security

- Redaction reads each object of a log entry once and writes at most 10,000 items
  of the context. Before, an object that refers back to itself was copied again on
  each path, and logging it could take all memory (CWE-770). Such an object is now
  written as `[CIRCULAR <class>]`, and `[ITEM_LIMIT]` marks a cut. Update if your
  application logs objects.
- Redaction fails closed: a text that a pattern cannot search is replaced whole by
  `[REDACTION_FAILED]`, and an object that throws while it is read by
  `[UNREADABLE <class>]`. Before, the text was written as it was. Check your own
  patterns with the `u` modifier: they cannot search text that is not UTF-8.
- Redaction masks the elements of an `ArrayObject`, `ArrayIterator` or `SplFixedArray`
  in a log entry. Before, they were written as they were, a password under its own
  name included (CWE-532). A collection with something to mask is written as an array
  of its elements, so one with list keys becomes a JSON list instead of an object.
  Update if your application logs such collections.
- An exception from a log processor no longer reaches the code that logs. The entry
  is written without its message and context, and names the processor.
- Bytes that are not UTF-8 no longer keep a log entry or a span out of the log, or
  the rest of a batch out of `JsonExporter`: they are written as U+FFFD.
- `MetricsMiddleware` labels a method that is not one of HTTP (RFC 9110, PATCH and
  QUERY) `_OTHER`, so the number of series has a limit (CWE-770). A dashboard on
  other methods, such as those of WebDAV, sees them together.
- Recording an event on a span and adding the request ID to a log entry never change
  the variables of the caller. Before, both wrote through the PHP references in the
  array they were given.
- `BufferedLogger` exports each entry as the wrapped logger wrote it, after
  its processors, redaction included. The copy for a `Logger` of the
  application is redacted with the built-in rule. An entry that the wrapped
  logger drops is no longer exported. Update when you use `BufferedLogger`
  with an exporter.
- A trace or span id, an `X-Request-ID`, a metric name and the type of a
  `SecurityEvent` are refused when they end in a line break. A malformed B3
  parent id and a `tracestate` with control characters are left out of the
  context.

### Fixed

- Two label sets that hold `,` or `=` in a name or a value stay two series. Before,
  `{a="b,c=d"}` and `{a="b", c="d"}` were added up in one counter, gauge or
  histogram. In a snapshot, the key of a series with such labels is now escaped and in
  square brackets, as in `requests[a=b%2Cc%3Dd]`; other keys and the exported labels are
  unchanged.
- `FileHandler::rotate()` deletes only the files it names for that channel:
  rotating `app` also deleted the old files of a channel such as `app-http`.
- `JsonExporter` writes a `LogEntry`, with the level by its name; it threw a
  `JsonException`. An item that has no JSON form leaves a line with `export_error`,
  and the other items of the batch are written.
- A failure of the exporter of a `BufferedLogger` no longer reaches the
  logging call or the destructor; the batch is dropped, as with spans.
- Without `metrics.buckets` the provider uses the default buckets of
  `MetricRegistry`; every histogram had only `+Inf`. A scrape shows more
  series per histogram. The defaults suit seconds: set the buckets in
  milliseconds for the durations this library records.
- The SDK and scope versions in telemetry are those of the package; they said
  4.0.0.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  The other KaririCode packages of the application must accept Exception 3 too: `kariricode/logging` does
  from 5.3 on, `kariricode/configurator` from 7.1 on.
- The `fail-closed` group also covers redaction, trace headers, the classes the
  queue worker restores and the arguments of security events.
- Composer suggests `ext-pdo`, which `DatabaseCheck` needs, and no longer
  `ext-apcu`, which nothing used.
- Adopt KaririCode DevKit 1.15.0 and its first-party cognitive complexity checks (Specification 4.10.1, E-099), replacing the abandoned external rule. CI PHAR pins and the tool lock are updated; the analysis scope and complexity limits are unchanged.
- The instruction baseline was measured again on PHP 8.4.28 with Valgrind 3.24.0; the workload and the 1% tolerance are the same.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).

## [7.0.0] - 2026-12-22

A major release: `fromConfigReader()` lets a reader's failure through and
refuses a value of the wrong type, and building the logger, which `boot()`
does, refuses a `logging.level` that names no level. 6.x fell back to the
default in all three cases (§32.3 of the Specification). To upgrade,
correct the setting the exception names. With kariricode/configurator 7.0,
the dot-path defaults of `ObservabilityConfigProvider` load as nested
values; under 6.0.1 they failed its validation.

### Security

- A value whose name announces a secret (`password`, `X-Api-Key`,
  `Authorization`, `cookie`, `private_key`…) is masked whole in the context of
  every log entry, nested arrays and the public properties of plain objects
  included ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).
  Before, `RedactionProcessor` only searched values for known shapes, so
  `['password' => 'hunter2']` was written in clear (CWE-532).
- Messages also lose passwords in URLs, DSNs, JSON and assignments, the value
  of `Authorization` and `Cookie` headers, and PEM private keys.
- Spans follow the same rule as they record attributes, events, exception
  messages and the status description, so no exporter receives a secret.
  Before, spans had no redaction. A `session.id` attribute, an email address
  or a card number in a span now reads as a marker.

### Changed

- `fromConfigReader()` no longer hides failures. An exception thrown by the reader propagates, and a value of the wrong type throws `InvalidSettingException::wrongType()` (`OB_8208`) naming the setting; before, both fell back to the default silently. Numeric strings are still converted for int and float settings.
- `ObservabilityConfigProvider::DEFAULTS` is the only place a default value is written: `fromConfigReader()` and the service factories take their fallbacks from it, where three copies could drift before. `tracing.cb_threshold` (5) and `tracing.cb_cooldown` (30) are declared there and read by `fromConfigReader()`.
- A `logging.level` that names no level throws `InvalidSettingException::unknownLogLevel()` (`OB_8208`) when the logger is built, which `boot()` does. It used to become `Debug`, so a typo such as `Warnig` made production log everything.

## [6.1.1] - 2026-12-21

### Changed

- SECURITY.md: private vulnerability reports go to security@kariricode.org,
  and a "Policy boundaries" section states what the policy covers.
- Tests build PSR-7 messages and PSR-17 factories with `kariricode/http` instead of
  `nyholm/psr7` and `psr/http-factory`.
- `psr/http-client` leaves `require-dev`: `kariricode/http` 6.2 brings the PSR-18
  interfaces with its own `HttpClient`, so every development dependency is a
  KaririCode package.

### Fixed

- Declare the mbstring PHP extension in Composer. Span attribute limits use
  multibyte string functions, so installation now reports a missing extension
  before a tracing call reaches it.

## [6.1.0] - 2026-12-18

### Added

- `ObservabilityServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [6.0.0] — 2026-12-17

Bridges to the logging and the HTTP transport of the application, through
PSR-3, PSR-18, the W3C `traceparent` string and callbacks, never through
another component's classes (§31; ADR-023); names of the domain, one class
per failure, and the removal of what 5.1.0 deprecated (ADR-024). Codes,
families and messages stay.

### Changed

- **Breaking:** `Core\Logging\PsrLogger` is `Core\Logging\LoggerAdapter`,
  and the provider's `psrLoggerFactory()` is `loggerAdapterFactory()`. The
  container still binds `Psr\Log\LoggerInterface` to it.
- **Breaking:** `Core\Tracing\TracerImpl` is `Core\Tracing\Tracer`, and
  `Core\Tracing\SpanImpl` is `Core\Tracing\Span`; they implement the
  `Contract\Tracer` and `Contract\Span` interfaces, which keep their names.
- **Breaking:** one final class per code. `ConfigurationException`,
  `ExportException`, `InvalidMetricException`,
  `InvalidTraceContextException` and `ServiceResolutionException` give way
  to `InvalidTraceIdException` (8200), `InvalidSpanIdException` (8201),
  `InvalidSamplingRatioException` (8203), `DiscoveryUnavailableException`
  (8204), `DecoratorUnsupportedException` (8205),
  `DecoratorCacheUnwritableException` (8206),
  `ProviderNotRegisteredException` (8207), `InvalidSettingException`
  (8208), `ExportFailedException` (8210),
  `ExportStreamUnavailableException` (8214), `RedactionRequiredException`
  (8215), `InvalidMetricNameException` (8220), `NegativeIncrementException`
  (8221), `ServiceTargetMissingException` (8241) and
  `UnexpectedServiceTypeException` (8242). Their named constructors are
  `malformed()`, `outsideUnitInterval()`, `classFinderMissing()`, the
  twelve decorator rules of 5.1.0, `notAWritableDirectory()`,
  `bootBeforeRegister()`, `outOfRange()`, `applicationLoggerMissing()`,
  `reportedBy()`, `cannotOpen()`, `disabledInProduction()`, `onCounter()`,
  `noObjectFor()` and `entryOfAnotherType()`. Every exception's private
  constructor fixes its code (§8.4).

### Removed

- **Breaking:** `ConfigurationException::decoratorUnsupported()`, deprecated
  in 5.1.0: each refusal has its own named constructor, such as
  `methodReturnsByReference()`.

### Added

- `Integration\ApplicationLogHandler`: hands each log entry to a PSR-3 logger, such
  as a kariricode/logging channel, with `trace_id` and `span_id` in the
  context (`includeTraceFields: false` leaves them out).
- `logging.application_logger` (default `false`): the provider writes through the
  `LoggerInterface` the application bound before `register()`; with none,
  `InvalidSettingException::applicationLoggerMissing()` (8208).
- `Integration\CurrentTraceparent`, bound by the provider: the W3C
  `traceparent` of the active span, for kariricode/logging's
  `TraceContextProcessor` or any component that stamps its records with
  the trace.
- `Integration\ObservableGauges`: a `MetricCollector` decorator that reads
  gauges from callbacks on every `collect()`, such as the `HandlerMetrics`
  of kariricode/logging's `ObservabilityBridge`; a callback that throws is
  skipped and counted in `$skippedReads`.
- `OtlpJsonExporter::withTransport()`: a closure that sends the payload in
  place of the PHP-stream request; `Integration\HttpClientTransport` adapts a
  PSR-18 client and PSR-17 factories to it.
- `composer.json` suggests kariricode/logging and psr/http-client;
  psr/http-client joins `require-dev`.
- Tests of the OTLP payload through the transport port, without a network.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-022). Nothing a 5.0
caller uses is removed; codes and families stay.

### Added

- Twelve named constructors for the decorators code 8205 refuses (§8.4,
  E-073): `targetNotAnInterface()`, `implementationNotOfInterface()`,
  `implementationAnonymous()`, `interfaceHasProperties()`,
  `methodReturnsByReference()`, `instrumentedParameterByReference()`,
  `reflectionTypeUnknown()`, `staticReturnType()`,
  `parentWithoutParentClass()`, `objectDefaultValue()`,
  `decoratorNotOfInterface()` and `generatedClassMissing()`.
- Typed failure data, `public private(set)`: `$setting`, `$interface`,
  `$implementation`, `$method`, `$parameter`, `$className`, `$type`,
  `$exporter`, `$metric`, `$handler`, `$serviceId`, `$expectedType`.
- The lane runs with JIT too; `ExceptionShapeTest` and `TestNamesTest` in
  the conformance suite.

### Changed

- `DecoratorSourceGenerator` throws each refusal where it finds it,
  carrying the interface and the class in an `@internal`
  `DecorationTarget` instead of a closure that built the exception (E-074).
- The messages of `ContextSlotException`, `ExportException`,
  `InvalidMetricException`, `LogHandlerException` and
  `ServiceResolutionException`, and of the decorator refusals, quote the
  names they carry.
- `shouldSample` keeps its name, which the OpenTelemetry trace SDK
  imposes; the conformance suite records why (E-089).
- Six inline overrides name the analyser limitation beside them (E-077).
- The 437 tests with a `test` prefix take the name of the behaviour they
  check (§19.8, E-091).
- The lane reads every span and the counter, keeps the cycle collector off
  and fails when a count differs (§13.4, E-094); its counts replace the
  5.0.0 baseline, and 5.1.0 counts within 0.01% of 5.0.0 on it.
- The PER-CS rule set takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- `ConfigurationException::decoratorUnsupported()`, which takes a text:
  use the named constructor of the rule. It goes in 6.0.0.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Observability\Exporter\` | `KaririCode\Observability\Core\Exporter\` |
  | `KaririCode\Observability\HealthCheck\` | `KaririCode\Observability\Core\HealthCheck\` |
  | `KaririCode\Observability\Logging\` | `KaririCode\Observability\Core\Logging\` |
  | `KaririCode\Observability\Metrics\` | `KaririCode\Observability\Core\Metrics\` |
  | `KaririCode\Observability\Middleware\` | `KaririCode\Observability\Core\Middleware\` |
  | `KaririCode\Observability\Sampling\` | `KaririCode\Observability\Core\Sampling\` |
  | `KaririCode\Observability\Security\` | `KaririCode\Observability\Core\Security\` |
  | `KaririCode\Observability\Tracing\` | `KaririCode\Observability\Core\Tracing\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Fixtures` becomes `Fixture`).
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.11.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.0.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.
- `composer perf-cachegrind` (`kcode perf:cachegrind`, where Valgrind is
  installed) counts the instructions behind the README's performance
  figures and fails when they grow more than 1% over the committed
  baseline.

## [4.0.0] — 2026-11-27

Spec V4.3.3 and kariricode/contract 2.11 alignment (2026-10-01), then the exception model of kariricode/exception 2.0 and the ecosystem toolchain (2026-11-27). First release on Packagist.

### Breaking
- **Exception bases** (ADR-021):
  - the eight exceptions extend the kariricode/exception base of their family; `ObservabilityException` is removed, so catch a family or check `$e->errorCode instanceof ObCode`;
  - `$e->errorCode` is an `ObCode` case (`getCode()` keeps the integer), and messages start with `[OB_<code>]`;
  - the SPL parent follows the family: `\InvalidArgumentException` (Configuration), `\DomainException` (Validation), `\LogicException` (ContainerFailure), `\RuntimeException` (Runtime).
- **Context.** Trace context lives in `KaririCode\Contract\Context\ContextStorage` (ADR-012):
  - `Contract\ContextStorage`, `StaticContextStorage`, `ContextPropagation` and the baggage API are removed;
  - `FiberContextStorage` now implements the contract (`store`, `find`, `clear`).
- **Tracer.** `Tracer::startSpan()` and `Observability::startSpan()` accept `Span|SpanContext|null $parent`.
- **Exceptions.** Factories moved to final family classes (on the kariricode/exception bases since ADR-021, above):
  - `InvalidTraceContextException`, `InvalidMetricException`, `ConfigurationException`;
  - `ExportException`, `LogHandlerException`, `ContextSlotException`, `ServiceResolutionException`.
- **Codes:**
  - moved: 8250→8204, 8251→8241, 8252→8205, 8253→8206;
  - retired: 8202, 8211–8213, 8222, 8240.
- **Provider.** `ObservabilityServiceProvider` implements contract `DI\ServiceProvider`: `register(BindableContainer)` then `boot()` with no argument.
- **Configuration readers:**
  - `fromConfigurator(object)` → `fromConfigReader(\Closure)`;
  - `ConfiguratorBridge::createFromConfigurator()` / `providerFromConfigurator()` → `createFromConfigReader()` / `providerFromConfigReader()`.
- **Middleware.** The three middlewares are PSR-15 (`process(ServerRequestInterface, RequestHandlerInterface)`); the route comes from the `_route` attribute.
- **Integrations.** `ObservabilityBridge` no longer takes a context storage.
- **Resilience constructors** (ADR-013):
  - `CircuitBreakingExporter($delegate, ?CircuitBreaker, ?BreakerThresholds, ?Clock)`;
  - `RateLimitedLogger($delegate, ?RateLimiter, ?LogRate, ?Clock)`;
  - `BatchExporter` / `AsyncBatchExporter($delegate, $batchSize, ?RetryPolicy, ?Closure $sleep)`.
- **Queue.** `QueueExporter` takes a `TelemetryQueue`; `QueueExporter::runWorker()` → `QueueWorker::run()`.
- **Class discovery.** `ClassDiscoveryScanner` takes a class-finder closure, and its `register*()` methods take a `BindableContainer`.
- **Smaller signatures.** `LogEntry::create()` keeps `(level, message, context)`; `Contract\Clock` extends PSR-20.
- **P2 round** (ADR-016, ADR-017):
  - `TracerImpl($exporter, ?TracerOptions, ?ContextStorage, ?Clock)`;
  - `SpanImpl($context, $name, $kind, ?SpanOptions)`;
  - `InstrumentedCallable(Closure, MethodMetadata, Telemetry)`;
  - `ServiceInstrumentor(..., Clock)`;
  - `ObservabilityProcessor::decorate(Telemetry, Processor, ?string)`;
  - `ObservabilityEventPublisher::onSpanStarted(Span)` and `onSpanEnded(SpanImpl)`;
  - `MetricCollector::collect()` returns `MetricSnapshot` (`->counters`, not `['counters']`);
  - `logging.redaction = false` is rejected in production (8215).

### Added
- **`Exception\ObCode`**: the eighteen codes of block 8200–8249, prefix OB, checked against CODE-BLOCKS.md of kariricode/exception (ADR-021).
- **`CONTRIBUTING.md`** and **`SECURITY.md`**.
- **Security events** (ADR-018):
  - `Security\SecurityEvent` (OWASP Logging Vocabulary) and `Security\SecurityEventRecorder`;
  - the provider binds a recorder on a `security` channel that is never rate limited;
  - `RequestIdMiddleware` and `QueueWorker` report their own refusals when given a recorder.
- **Configuration:** `logging.stream` sets where the provider's log handler writes (default `php://stderr`).
- **Tests:** mutation-driven tests for the pipeline decorators, the metric registry, health checks and the log pipeline; MSI 83.20 % over all of `src`.
- **Signing-key rotation:** `PayloadSigner($current, ...$previousKeys)`.
- **Documentation:**
  - ASVS 5.0 Level 2 map for V16 (`docs/security/`);
  - ADR-019: profiles signal deferred while OpenTelemetry Profiles is alpha.
- **Parameter objects:** `Core\Telemetry`, `Configuration\TracerOptions`, `Tracing\SpanOptions`.
- **Metrics:** `Metrics\MetricSnapshot` (clones).
- **Export:** `Exporter\ExpositionWriter`.
- **Queue signing:** `Integration\PayloadSigner` (HMAC-SHA-256) and `QueueWorkerOptions::$signer`.
- **Tests:** seeded property-based suite in `tests/Unit/Property` (9 properties × 200 runs).
- **Tracing context:**
  - `Tracing\ActiveSpans`, `CurrentContext`, `ContextCarrier` (capture/restore, Queue ADR-016 names);
  - `IdGenerator` (`Random\Randomizer`);
  - `ValueObject\RequestId`.
- **Interoperability:** `Logging\PsrLogger` (PSR-3), `Configuration\ObservabilityConfigProvider` (contract `ConfigProvider`).
- **Resilience settings:**
  - `Configuration\LogRate`, `BreakerThresholds`, `QueueWorkerOptions` (code 8208 when out of range);
  - `Exporter\ExponentialBackoffPolicy` (contract `RetryPolicy`) and `ExportRetrier`.
- **Ports:** `Contract\TelemetryQueue` and `Integration\QueueWorker`.
- **Tooling** (ADR-015):
  - `tools/complexity.php` with a shrink-only baseline;
  - `tools/secret-scan.php`, `tools/sbom.php` (CycloneDX 1.5);
  - `infection.json.dist`;
  - CI with actions pinned by commit SHA;
  - scripts `complexity`, `infection`, `security`, `sbom`.
- **Conformance checks:** no static state, no duck typing, one family per exception, registry codes, G4 keys, root configs, committed lock.

### Changed
- **Toolchain** (ADR-020): KaririCode Devkit installs PHPUnit 11.5.56, PHPStan 2.3.7 with the cognitive-complexity rule, Psalm 6.19.1, PHP-CS-Fixer 3.95.27 and Infection 0.35.5 from `devkit.php`; `require-dev` keeps only `nyholm/psr7 ^1.8.2` and `psr/http-factory ^1.1`.
  - the ecosystem's `tools/complexity.php`, `tools/sbom.php` and secret scan (with a self-test) replace the package's own;
  - `composer infection` → `composer mutation`, `composer quality` → `composer check`; `infection.json.dist` → `infection.json5`;
  - `composer.lock` is committed, resolved from Packagist; `composer security` audits it and the toolchain's lock, and runs the new `fail-closed` test group;
  - CI runs the gates on PHP 8.4 and the suites on PHP 8.5 with the lowest dependencies; kcode is pinned by version and SHA-256.
- **Dependencies:** `kariricode/exception ^2.0.2` is required.
- **Metadata:** `extra.kariricode.error-code-range` is `OB 8200–8249`; `branch-alias` `dev-main` → `4.x-dev`.
- **Dev dependencies:** `infection/infection` constraint `^0.35`; `^0.29` excluded the version the gate was measured with.
- **Dependencies:** `kariricode/contract ^2.11`, `psr/clock`, `psr/http-message`, `psr/http-server-middleware` and `psr/log` are required.
- **Metadata:** `extra.kariricode` declares ARFA 1.3 L1, ASVS 5.0 L2 and spec 4.3.3.
- **Time through `Clock`:** the logger, sampling processor, health checker, HTTP metrics and rate limiter read it; randomness goes through `Randomizer`.
- **Messages** never contain the rejected value (E-047).
- **Performance:** a sampled span costs about 5× a counter increment in the same run, up from 3.5×, for per-context span state; absolute figures vary by up to a quarter between runs on the reference host (REVIEW-003).
- **Documentation (G2) and named arguments (§30)**, 2026-12-06:
  - every type docblock carries the five comment elements of Spec V4.3.3 §17 (preconditions and thread-safety, side effects, an example, references), and `ArfaConformanceTest` checks them;
  - every call with three or more arguments names them, `sprintf()`-style calls excepted, and `ArfaConformanceTest` checks it; SecurityEvent's named constructors name their vocabulary arguments (`userId:`, `resource:`);
  - docblocks that described behaviour the code does not have are corrected: LogHandler (a handler may throw; the logger catches it), FileHandler (rotate() deletes, writes never do), QueueWorker (payloads are verified when a signer is set), MetricView (only the label filter applies), BufferedLogger (every entry also reaches the wrapped logger at once).

### Fixed
- **Complexity.** Every §13 breach is fixed; the complexity baseline is empty.
- **Time.** The last direct `hrtime()` reads (instrumented calls, pipeline decorators) go through `Clock`.
- **Concurrency:** concurrent requests on one process no longer share the active-span stack.
- **Security:** a malformed or hostile `X-Request-ID` is replaced instead of being copied into every log line.
- **Docs:** the documentation no longer promises a per-metric cardinality guard.

## 4.0.0 development — verified review (2026-09-29)

Superseded note: the `kariricode/contract ^4.0` requirement of this pass was wrong — the contract stays on 2.x (see the section above).

### Breaking
- `Span::setStatus()` takes `SpanStatus` (pure enum) instead of `'ok'|'error'|'unset'` (ADR-009).
- `ObservabilityManager` renamed to `ObservabilityFacade` (Spec V4.0: no vague names).
- `ConfiguratorBridge::fromArray()` renamed to `createFromConfig()` (E-004).
- `Traced::$errorStatus` removed (it was never read).
- `CircuitBreakingExporter::state()` / `consecutiveFailures()`, `QueueExporter::pendingCount()`, `RateLimitedLogger::droppedCount()` became properties (property hooks / asymmetric visibility).
- `ObservabilityProxy` no longer forwards property access (`__get`/`__set`/`__isset` removed); use `unwrap()`.
- Provider: `circuitBreakingExporterFactory()` and `rateLimitedLoggerFactory()` replaced by config keys wired into the real chain; SIGTERM/SIGINT handlers are no longer installed.
- `SpanEndedEvent::$status` and `ObservabilityEventPublisher::onSpanEnded()` use `SpanStatus`.
- `Span` identity is exposed as properties (`$span->traceId`, `->spanId`, `->parentSpanId`, `->name`, `->kind`, `->spanContext`); `SpanImpl` export accessors (`status()`, `attributes()`, `events()`, `startNano()`, `endNano()`, `statusDescription()`) and `TracerImpl::resource()`/`sampler()` became properties (ADR-011).
- `HealthChecker::run()` returns a `HealthReport`; `HealthResult` carries a `HealthStatus` enum and the probe duration instead of `bool $healthy`. `CacheCheck`/`DatabaseCheck` no longer implement `__invoke()`.

### Fixed
- Provider exported every span to `NullExporter`; `tracing.exporter` / `tracing.otlp_endpoint` now feed the chain the tracer actually uses.
- The final partial batch stayed in `BatchExporter` at request end: `Tracer::flush()` now force-flushes the chain.
- OTLP timestamps came from `hrtime()` (arbitrary origin); `SystemClock` now yields Unix-epoch nanoseconds.
- Prometheus text output contained dotted names and exemplars, which make a scrape fail; names are sanitized and exemplars move to the OpenMetrics mode.
- Sequential root spans shared one trace ID for the tracer's lifetime (fatal in long-running workers).
- Finished spans accumulated forever when the tracer had no exporter; exporter exceptions escaped `Span::end()`.
- `QueueExporter` JSON-encoded spans (private state lost); it now uses `serialize()` with `allowed_classes`.
- Registering instrumented proxies replaced typed services (TypeError for consumers); they are now registered under `observability.instrumented.{FQCN}`.
- Pipeline decorators produced invalid metric names for anonymous processors.
- Log timestamps came from `hrtime()` and were rendered near 1970; `JsonFormatter` also formatted local time with a `Z` (UTC) suffix.
- `OtlpJsonExporter` judged success by the first status line; after a redirect the final one decides.
- `SamplingProcessor` kept one bucket per distinct message forever (unbounded memory in workers); it now evicts the least recently used beyond `maxTrackedMessages`.
- `DatabaseCheck` reported a healthy PostgreSQL server as unreachable (pdo_pgsql rejects `ATTR_TIMEOUT`).
- `CircuitBreakingExporter` read `microtime()` directly; it now takes a `Clock`.
- Metric labels are canonicalized (sorted), so exposition no longer depends on call order.
- `phpstan.neon` was invalid for PHPStan 2 (removed option, missing excluded path).
- The test suite never ran (duplicate class declaration); tests restructured one class per file.

### Added
- `SpanStatus` and `CircuitState` pure enums; `PrometheusExporter` OpenMetrics mode and `contentType()`.
- `ClassDiscoveryScanner::registerClassesInContainer()` and `proxyId()`; `QueueExporter::runWorker(shouldStop:)`.
- Conformance suite for errata E-001…E-009, section markers, one class per file, strict types, vague names.
- `DecoratorFactory` / `DecoratorSourceGenerator`: generated, type-safe decorators for interface-typed services; Provider keys `instrumentation.decorate` and `instrumentation.cache_dir`; error codes 8252/8253.
- `HealthStatus` enum, `HealthReport` value object.
- `#[\Override]` on every method that implements or overrides a parent (131 methods).
- `benchmarks/run.php`, `.php-cs-fixer.dist.php` (PER-CS 3.0), Psalm issue handlers with written rationale.
- LICENSE, CHANGELOG, `.gitignore`, `.gitattributes`.
