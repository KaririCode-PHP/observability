# KaririCode Observability

[![CI](https://github.com/KaririCode-PHP/observability/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/observability/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/observability)](https://packagist.org/packages/kariricode/observability)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Traces, metrics and structured logs behind one facade, with OpenTelemetry-compatible wire formats.

When a request is slow or fails in production, you need to know which call took
the time, how often it happens and what the code logged at that moment. This
library records the three (traces, metrics and logs) with one trace ID between
them, and writes them in formats that tracing backends and Prometheus read.

Use it to follow a request across services, to serve a metrics endpoint for
request rates and latencies, to time the methods of a service with an attribute,
or to answer a health probe. It needs no framework, no PHP extension beyond
mbstring and no vendor agent. To look at the data you run a backend, such as an
OpenTelemetry collector or a Prometheus server; for development, spans can go to
a JSON file and logs go to standard error.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Tracing](#tracing)
- [Metrics](#metrics)
- [Logging](#logging)
- [Exporters](#exporters)
- [Middleware](#middleware)
- [Auto-instrumentation](#auto-instrumentation)
- [Health checks](#health-checks)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Application code receives one object, the facade, and calls it to log, count,
measure and start spans. A provider builds everything behind it from one
configuration array: the tracer, the metric registry, the logger with its
redaction, and the export chain. The active span belongs to the current execution
context, so logs and child spans find it without you passing it around, also when
one process serves concurrent requests.

| You want to | Use | See |
|---|---|---|
| see where a request spends its time, across services | spans, `traceparent` propagation and OTLP export | [Tracing](#tracing) |
| serve `/metrics` to Prometheus | the metric registry and the Prometheus exporter | [Exporters](#exporters) |
| trace and count every HTTP request | the PSR-15 middleware | [Middleware](#middleware) |
| time a method without editing its body | `#[Traced]`, `#[Metered]`, `#[Logged]` | [Auto-instrumentation](#auto-instrumentation) |
| find the logs of one trace | the enrichment of the logger, or the trace given to your own logger | [Logging](#logging) |
| follow a job from the request to the worker | the context carrier | [Context propagation](#context-propagation) |
| keep a slow collector out of the request | queue export and a worker | [Ecosystem](#ecosystem) |
| record failed logins in a standard vocabulary | security events | [Security events](#security-events) |
| answer a readiness probe | health checks | [Health checks](#health-checks) |

**Boundaries.** The library records and sends; the backend stores, draws and
alerts. The application chooses the backend, protects the metrics endpoint and
decides what it puts in spans, labels and logs. For logging alone, with files,
rotation and sockets, use
[`kariricode/logging`](https://github.com/KaririCode-PHP/logging); the two work
together ([Logging of the application](#logging-of-the-application)).

## Features

**Signals**

| Signal | What you record | Where it can go |
|---|---|---|
| Traces | spans with kind, status, attributes, events and exceptions | OTLP/HTTP with JSON, a JSON stream, or your own exporter |
| Metrics | counters, gauges, histograms; a summary is stored as a histogram | Prometheus text 0.0.4 or OpenMetrics 1.0, served by you or written to a file |
| Logs | structured entries at the eight RFC 5424 levels | a stream, a daily file, or the application's PSR-3 logger |

**Traces**

- **Propagation.** W3C Trace Context, the default, or Zipkin B3; a carrier takes the
  trace through a queue. [Context propagation](#context-propagation)
- **Sampling.** All, none, or a share of traces, following the decision of the
  caller. [Sampling](#sampling)
- **Limits.** The number of attributes and events and the length of attribute values are
  bounded for each span, and secrets are masked in attributes and events. [Span limits](#span-limits)

**Metrics**

- **Cardinality.** Views remove labels before a series is stored. [Metrics](#metrics)
- **Exemplars.** A sample can point to the trace behind it, in OpenMetrics mode.
  [Metrics](#metrics)
- **Gauges from callbacks.** Read a figure that another component keeps, at each
  scrape. [Logging of the application](#logging-of-the-application)

**Logs**

- **Processors.** Trace and request IDs, redaction by name and by shape,
  fingerprints, and a limit for repeated messages. [Logging](#logging)
- **PSR-3.** An adapter for code that expects a PSR-3 logger. [PSR-3](#psr-3)
- **Rate limit.** Caps the lines below Error; errors always pass.
  [Rate limiting](#rate-limiting)
- **Security events.** Logins, lockouts, denied access and rate limits in the OWASP
  Logging Vocabulary, logged on their own channel and counted.
  [Security events](#security-events)

**Instrumentation**

- **HTTP.** PSR-15 middleware for server spans, request metrics and request IDs, and
  hooks for routers without PSR-15. [Middleware](#middleware)
- **Attributes.** Applied through a wrapped callable, a proxy, or a generated
  decorator that keeps the interface of the service.
  [Auto-instrumentation](#auto-instrumentation)
- **Pipelines and events.** Decorators for processor pipelines, hooks around an event
  dispatcher, and telemetry events for your own listeners, published where you call
  the hook.
  [Processor pipeline](#processor-pipeline), [Events](#events-routing-and-configuration)

**Export and operation**

- **Batches and retries.** Spans leave in batches, with backoff between attempts; a
  batch that keeps failing is dropped. [Exporters](#exporters)
- **Circuit breaker.** Optional: stops calling a backend that keeps failing.
  [Ecosystem](#ecosystem)
- **Queue export.** The request enqueues and a worker sends. You give the queue, and a
  signer to both sides so that the worker refuses an altered payload; without it,
  nothing is signed. [Ecosystem](#ecosystem)
- **Health checks.** Probes for a database, a cache or anything callable, in one report.
  [Health checks](#health-checks)
- **Tests.** A clock you move by hand, handlers that capture entries and exporters
  that discard. [SPEC-001](docs/spec/SPEC-001-observability.md)

**Integrations**, each optional: a `kariricode/contract` container, any PSR-18 client
to send OTLP, `kariricode/configurator`, `circuit-breaker`, `rate-limiter`,
`class-discovery` and `logging`, and the context storage of a Swoole, RoadRunner or
FrankenPHP runtime. The [Ecosystem](#ecosystem) table says what happens without each
one.

## Requirements

- PHP >=8.4 with ext-mbstring, which measures the span attribute limits
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- [psr/clock](https://packagist.org/packages/psr/clock) ^1.0
- [psr/http-message](https://packagist.org/packages/psr/http-message) ^2.0
- [psr/http-server-middleware](https://packagist.org/packages/psr/http-server-middleware)
  ^1.0
- [psr/log](https://packagist.org/packages/psr/log) ^3.0

## Installation

```bash
composer require kariricode/observability
```

## Usage

This example needs no backend: spans go to a file, and the metrics are rendered as
Prometheus would read them.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Observability\Core\Exporter\JsonExporter;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;

$spans = sys_get_temp_dir() . '/kariricode-spans-' . bin2hex(random_bytes(4)) . '.ndjson';

$provider = new ObservabilityServiceProvider([
    'service_name'    => 'order-service',
    'service_version' => '1.4.0',
    'environment'     => 'development',
    'tracing'         => ['exporter' => new JsonExporter($spans)],
    'metrics'         => ['buckets' => [50.0, 100.0, 250.0, 1000.0]],
]);
$obs = $provider->observabilityFactory();

$span = $obs->startSpan('order.checkout', SpanKind::Server);
$obs->log(LogLevel::Info, 'Checkout started', ['order_id' => 42]);
$obs->increment('orders_total', 1.0, ['channel' => 'web']);
$obs->histogram('checkout_duration_ms', 184.2);
$span->end();
$obs->flush();

$exported = json_decode((string) file_get_contents($spans), associative: true);
$metrics = (new PrometheusExporter($provider->metricCollectorFactory()))->render();

assert($exported['name'] === 'order.checkout');
assert($exported['trace_id'] === $span->traceId);
assert(str_contains($metrics, 'orders_total{channel="web"} 1'));
assert(str_contains($metrics, 'checkout_duration_ms_bucket{le="250"} 1'));
```

It also writes one JSON log line to standard error, with the message
`Checkout started` and the same trace ID.

In production, give the provider the address of a collector instead of an exporter:

```php
// illustrative — needs an OpenTelemetry collector at otel-collector:4318
use KaririCode\Observability\Provider\ObservabilityServiceProvider;

$provider = new ObservabilityServiceProvider([
    'service_name' => 'order-service',
    'environment'  => 'production',
    'tracing'      => [
        'sample_rate'   => 0.25,
        'otlp_endpoint' => 'http://otel-collector:4318/v1/traces',
    ],
]);
```

The provider registers a shutdown function that drains every batching layer when the process exits.

### With a container

The provider implements the contract's `ServiceProvider`:

```php
// illustrative — $provider comes from your application or an earlier example
$provider->register($container); // BindableContainer: 13 singleton bindings, nothing resolved
$provider->boot();               // facade, shutdown hook, auto-instrumentation
```

`register()` keeps a `ContextStorage` or a PSR-3 `LoggerInterface` the container already has — the runtime's storage, the application's logger. `boot()` before `register()` throws `ProviderNotRegisteredException` (8207). A failing optional instrumentation step is logged as a warning and does not stop the boot.

### Long-running workers

RoadRunner, Swoole and queue consumers own their signals. Call `shutdown()` from your own handler:

```php
// illustrative — needs ext-pcntl
pcntl_signal(SIGTERM, static function () use ($obs): void {
    $obs->shutdown(); // exports the tail of the last batch
    exit(0);
});
```

### Provider configuration

| Key | Default | Effect |
|---|---|---|
| `service_name`, `service_version`, `environment` | `unknown`, `0.0.0`, `production` | `Resource` attributes on every export |
| `logging.level`, `logging.channel`, `logging.redaction` | `Debug`, `app`, `true` | structured logger (redaction cannot be disabled in production) |
| `logging.stream` | `php://stderr` | where the provider's `StreamHandler` writes |
| `logging.application_logger` | `false` | `true` → writes through the `LoggerInterface` the application bound before `register()`, such as a kariricode/logging channel ([Logging of the application](#logging-of-the-application)) |
| `logging.rate_limit` (float) / `logging.rate_limiter` (`RateLimiter`) | off | wraps the logger in `RateLimitedLogger` |
| `tracing.enabled` | `true` | `false` → no-op spans, nothing exported |
| `tracing.sample_rate`, `tracing.batch_size` | `1.0`, `512` | root sampling ratio, batch threshold |
| `tracing.max_attributes`, `tracing.max_events` | `128`, `128` | span limits |
| `tracing.exporter` | — | any `Exporter` instance |
| `tracing.otlp_endpoint`, `otlp_headers`, `otlp_timeout_ms` | —, `[]`, `10000` | builds an `OtlpJsonExporter` |
| `tracing.circuit_breaker`, `cb_threshold`, `cb_cooldown` | `false`, `5`, `30` | inserts `CircuitBreakingExporter` (`true` for the built-in breaker, or a contract `CircuitBreaker`) |
| `tracing.retry_policy` | `ExponentialBackoffPolicy` | any contract `RetryPolicy` for the batch exporter |
| `metrics.buckets` | those of `MetricRegistry`, from 0.005 to 10 | upper bounds of every histogram, in the unit you record; the defaults suit seconds, and the durations this library records are in milliseconds |
| `instrumentation.classes` / `scan_dirs` + `discovery` | — | classes to instrument at boot (`discovery` is a class-finder closure) |
| `instrumentation.decorate`, `instrumentation.cache_dir` | — | interface → implementation bindings served by generated decorators (see [Auto-instrumentation](#auto-instrumentation)) |

Without `tracing.exporter` or `tracing.otlp_endpoint`, spans go to `NullExporter`.

kariricode/framework 6.1 boots `ObservabilityServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Tracing

### Span status

```php
// illustrative — $span comes from your application or an earlier example
use KaririCode\Observability\Enum\SpanStatus;

$span->setStatus(SpanStatus::Error, 'payment gateway timeout');
```

OpenTelemetry semantics (ADR-009):
- setting `Unset` is ignored and `Ok` is final;
- the description is kept only for `Error`;
- nothing changes after `end()`.

Instrumentation leaves successful spans `Unset`; HTTP server spans become `Error` only for 5xx.

### Span data

Identity is read through properties: `$span->traceId`, `$span->spanId`, `$span->parentSpanId`, `$span->name`, `$span->kind` and `$span->spanContext`. A recording `Span` (`Core\Tracing\Span`) also exposes `status`, `statusDescription`, `attributes`, `events`, `startNano` and `endNano`, public to read and private to write (ADR-011).

### Sampling

```php
// illustrative — $exporter comes from your application or an earlier example
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Core\Tracing\Tracer;

$tracer = new Tracer(
    $exporter,
    new TracerOptions(sampler: new ParentBasedSampler(new TraceIdRatioSampler(0.01))), // 1 %, same decision in every service
    $contextStorage,
);
```

A dropped trace yields a `NoopSpan`: nothing is recorded, but the IDs stay valid for propagation. Available samplers: `AlwaysOnSampler`, `AlwaysOffSampler`, `TraceIdRatioSampler`, `ParentBasedSampler`.

### Span limits

```php
use KaririCode\Observability\Configuration\SpanLimits;

$limits = new SpanLimits(maxAttributes: 128, maxEvents: 128, maxAttributeValueLength: 1024);
$limits = SpanLimits::unlimited(); // tests only
```

Attribute values are cut by characters, so UTF-8 sequences stay valid. The values inside an event, the message of an exception included, are not cut.

### Execution context

The tracer keeps no request state. The active spans live in the `ContextStorage` of kariricode/contract, one per execution context, so concurrent requests on one process never see each other's parents (Spec V4.11.0 §12):

- **PHP-FPM and the CLI:** `FiberContextStorage` is the default.
- **Swoole, RoadRunner and FrankenPHP:** bind the runtime's storage before `register()`, and the runtime clears it at the end of each request:

```php
// illustrative — $container comes from your application or an earlier example
use KaririCode\Contract\Context\ContextStorage;

$container->instance(ContextStorage::class, $runtimeContextStorage);
$provider->register($container);
```

The parent of a new span is, in order:
1. the explicit parent (a span, or a `SpanContext` extracted from headers);
2. the innermost active span;
3. a remote parent restored into the storage.

Otherwise the span starts a new trace, so workers never merge unrelated requests. Spans must end in the fiber that started them.

### Context propagation

```php
// illustrative — $span comes from your application or an earlier example
use KaririCode\Observability\Core\Tracing\ContextCarrier;
use KaririCode\Observability\Core\Tracing\Propagator\B3Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Enum\SpanKind;

$propagator = new W3CTraceContext();
$headers  = $propagator->inject($span->spanContext);  // ['traceparent' => '00-{trace}-{span}-01', ...]
$upstream = $propagator->extract($requestHeaders);    // ?SpanContext from untrusted input
$span     = $tracer->startSpan('message.consume', SpanKind::Consumer, $upstream);

// Across a queue: capture at dispatch, restore in the worker before the job runs
$envelopeHeaders = new ContextCarrier($contextStorage)->capture();
new ContextCarrier($workerContextStorage)->restore($envelopeHeaders);

$b3 = new B3Propagator(); // injects the single `b3` header; extracts single and X-B3-* headers
```

`ContextCarrier` uses the method names of kariricode/queue's `ContextPropagator` (Queue ADR-016), so an adapter there only delegates. `CurrentContext::of($storage)` returns the context a log line or an outgoing call should carry: the active span, else the remote parent.

## Metrics

```php
// illustrative — $span comes from your application or an earlier example
use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricDescriptor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\MetricType;

$registry = new MetricRegistry();

// Views strip high-cardinality labels before storage
$registry->addView(new MetricView('http.*', allowedLabels: ['method', 'status']));

// Descriptors feed # HELP (and # UNIT in OpenMetrics)
$registry->describe(new MetricDescriptor('http_request_duration_seconds', MetricType::Histogram, 'HTTP latency', 'seconds'));

// Exemplars link a sample to a trace (rendered only in OpenMetrics mode)
$exemplar = Exemplar::fromContext($span->traceId, $span->spanId, $seconds);
$registry->histogramWithExemplar('http_request_duration_seconds', $seconds, ['method' => 'GET'], $exemplar);
```

- **Names** may contain dots internally (`http.server.requests`); exposition sanitizes them.
- **Labels** are sorted before storage, so `['b' => 1, 'a' => 2]` and `['a' => 2, 'b' => 1]` are the same series.
- **Counters** reject negative increments (8221).
- **Buckets** of a `MetricRegistry` are 0.005 to 10 unless you give others, which suits seconds and not milliseconds.
- **Cardinality** has no hard per-metric limit; control it with `MetricView`.
- **Collection:** `collect()` returns a `MetricSnapshot` of clones (`->counters`, `->gauges`, `->histograms`), so a scrape is consistent while requests keep recording.

## Logging

```php
// illustrative — $clock comes from your application or an earlier example
use KaririCode\Observability\Core\Logging\Handler\StreamHandler;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\FingerprintProcessor;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Logging\Processor\SamplingProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Enum\LogLevel;

$logger = new StructuredLogger(LogLevel::Debug, clock: $clock);
$logger->addProcessor(new ContextEnrichmentProcessor($contextStorage)); // trace_id, span_id, request_id, hostname, pid
$logger->addProcessor(new SamplingProcessor(maxPerSecond: 100.0));      // per fingerprint; Error+ always passes
$logger->addProcessor(new RedactionProcessor());                        // by name (password, token…) and by shape
$logger->addProcessor(new FingerprintProcessor());                      // log.fingerprint for grouping
$logger->addHandler(new StreamHandler());
```

`FileHandler`, in place of `StreamHandler`, writes one file per channel and day; it deletes old files only when a scheduled job calls its `rotate()`, which takes one channel and only the files the handler names for it. A processor returning `null` drops the entry. Through the provider, redaction is on by default and `logging.redaction = false` is rejected when `environment` is `production` (8215). It masks a value whole when its name announces a secret (`password`, `X-Api-Key`, `Authorization`) and searches the rest for credentials and personal data; spans follow the same rule, always ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)). The handlers get an exception in the context as it is; `JsonFormatter` writes its class, message, code, file, line, calls (without their arguments) and previous exception, and masks them by the same rule. An object that refers back to itself is named there (`[CIRCULAR <class>]`), one that throws while it is read becomes `[UNREADABLE <class>]`, and a context is cut at 10,000 items, counting every level (`[ITEM_LIMIT]`). A text that a pattern cannot search is replaced whole by `[REDACTION_FAILED]`: with the `u` modifier, that is any text with a byte that is not UTF-8. When a processor throws, the entry is written without its message and context, with the name of the processor instead. For custom redaction, pass the patterns: `new RedactionProcessor(['/\bSSN-\d{3}-\d{2}-\d{4}\b/' => '[SSN_REDACTED]'])`, and the same ones to the `JsonFormatter` of your handlers, for the text of exceptions: `new StreamHandler(formatter: new JsonFormatter($patterns))`.

### PSR-3

Libraries typed against PSR-3 get the same pipeline:

```php
// illustrative — $provider comes from your application or an earlier example
$psr = $provider->loggerAdapterFactory(); // Psr\Log\LoggerInterface — also bound by register()
$psr->warning('Payment retried for order {id}', ['id' => 42]);
```

Levels are the eight RFC 5424 names; any other level throws `Psr\Log\InvalidArgumentException`.

### Rate limiting

Error and above are never dropped:

```php
// illustrative — $structured comes from your application or an earlier example
use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Integration\RateLimitedLogger;

$logger = new RateLimitedLogger($structured, $rateLimiter);                 // contract RateLimiter, key "observability.log"
$logger = new RateLimitedLogger($structured, rate: new LogRate(100.0, 200.0)); // built-in token bucket
$logger->droppedCount;
```

### Security events

Authentication, authorization and bypass attempts are recorded in the OWASP Application Logging Vocabulary. They go to a `security` channel that accepts Info and above and is never rate limited (ADR-018, ASVS 5.0 V16.3):

```php
// illustrative — $provider comes from your application or an earlier example
use KaririCode\Observability\Core\Security\SecurityEvent;

$security = $provider->securityEventRecorderFactory();
$security->record(SecurityEvent::authnLoginFail($userId));            // authn_login_fail:joebob1, WARN
$security->record(SecurityEvent::authzFail($userId, 'orders/42'));    // authz_fail:joebob1,orders/42, CRITICAL
```

Arguments are cleaned of separators and control characters. Every event also increments `security_events_total{event}`.

### Buffered logging

`BufferedLogger` logs immediately and also batches entries to an exporter. It flushes on batch size, on Critical and above, or on destruction. The exporter receives `LogEntry` items after the processors of the wrapped logger, so they are redacted when it has a `RedactionProcessor`, as the logger of the provider does; what the logger drops is not exported. When the wrapped logger is a `Logger` of your own, its copy goes through the built-in redaction. The entries in the buffer hold data: an array or a date in place of each object, and what an exception says in place of the exception, so an object that you change before the export is exported as it was logged. A batch whose export fails is dropped, and the exception does not reach your code. `JsonExporter` writes the entries as `JsonFormatter` does, and leaves a line with `export_error` for any other item that has no JSON form:

```php
// illustrative — $logger comes from your application or an earlier example
use KaririCode\Observability\Core\Exporter\JsonExporter;
use KaririCode\Observability\Core\Logging\BufferedLogger;

$buffered = new BufferedLogger(delegate: $logger, exporter: new JsonExporter('/var/log/app/bulk.ndjson'), batchSize: 100);
```

## Exporters

| Exporter | Use |
|---|---|
| `OtlpJsonExporter` | OTLP/HTTP JSON to Jaeger, Tempo or any collector — no `ext-curl`; only 2xx counts as success |
| `JsonExporter` | spans and log entries as NDJSON to a stream (`php://stderr` by default) |
| `PrometheusExporter` | scrape endpoint or node_exporter textfile |
| `BatchExporter` | batching + `RetryPolicy` (default: 2 retries, 10 ms base, ±25 % jitter) |
| `AsyncBatchExporter` | same with 3 retries and a 100 ms base; counts dropped batches (blocking, despite the name) |
| `NullExporter` | discard |

```php
// illustrative — $resource comes from your application or an earlier example
use KaririCode\Observability\Core\Exporter\BatchExporter;
use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;

$otlp = new OtlpJsonExporter(
    endpoint: 'http://tempo:4318/v1/traces',
    resource: $resource,
    timeoutMs: 10_000,
    headers: ['Authorization' => 'Bearer ' . getenv('OTLP_TOKEN')],
);

// Any contract RetryPolicy works; the built-in one is exponential with jitter
$batched = new BatchExporter($otlp, batchSize: 512, retryPolicy: new ExponentialBackoffPolicy(maxRetries: 5, baseDelayMs: 50));

// Prometheus text 0.0.4 — accepted by every Prometheus server
$prometheus = new PrometheusExporter($registry);
header('Content-Type: ' . $prometheus->contentType());
echo $prometheus->render();

// OpenMetrics 1.0 — exemplars, # UNIT (when the name ends with the unit), _total samples, # EOF
$openMetrics = new PrometheusExporter($registry, openMetrics: true);

// node_exporter textfile collector — written through temp file + rename
(new PrometheusExporter($registry, outputPath: '/var/lib/node_exporter/app.prom'))->export([]);
```

Timestamps are Unix-epoch nanoseconds, as OTLP requires (ADR-010). `SystemClock` produces them from a wall-clock anchor plus a monotonic delta.

## Middleware

PSR-15 middleware. Pipe them after routing, so that the matched route is in the `_route` request attribute, which kariricode/http sets:

```php
// illustrative — $handler comes from your application or an earlier example
use KaririCode\Observability\Core\Middleware\MetricsMiddleware;
use KaririCode\Observability\Core\Middleware\RequestIdMiddleware;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;

$handler->pipe(new RequestIdMiddleware($provider->contextStorageFactory()));
$handler->pipe(new TracingMiddleware($provider->tracerFactory()));
$handler->pipe(new MetricsMiddleware($provider->metricCollectorFactory()));
```

**`RequestIdMiddleware`:**
- keeps an incoming `X-Request-ID` only when it matches `[A-Za-z0-9._-]{1,128}`, and otherwise generates one, so a client cannot inject text into the logs;
- stores the ID for log enrichment and echoes it in the response.

**`TracingMiddleware`:**
- continues the incoming `traceparent` and names the span `METHOD route`;
- records the status code and marks only 5xx as `Error`;
- records an exception as an event of the span, with its class, code and message: known secrets are masked in the message, and the rest of the text reaches the backend;
- keeps only the class in the status of the span.

**`MetricsMiddleware`:**
- records `http.server.requests`, `http.server.responses`, `http.server.errors` and `http.server.duration_ms`;
- records the duration in milliseconds: with the default buckets every request over 10 ms falls in `+Inf`, so set `metrics.buckets` in milliseconds;
- labels them with the method and the route, never with the raw path: the route is `unmatched` when routing did not match, and a method that is not one of HTTP is `_OTHER`.

## Auto-instrumentation

```php
// illustrative — $provider comes from your application or an earlier example
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Enum\SpanKind;

final class OrderService
{
    #[Traced(spanName: 'order.process', kind: SpanKind::Server)]
    #[Metered(metricName: 'orders')]
    public function process(Order $order): Receipt { /* ... */ }
}

$instrumentor = $provider->instrumentorFactory();

// Call-site wrapper: the service keeps its type
$process = $instrumentor->wrapMethod($orderService, 'process');
$receipt = $process($order);

// Explicit proxy: NOT a subtype of OrderService (ADR-008)
$proxy = $instrumentor->createProxy($orderService);
$proxy->process($order);
$proxy->unwrap(); // the original instance
```

Each call produces a span, `orders_total`, `orders_errors_total` and `orders_duration_ms`. Success leaves the span `Unset`. An exception sets `Error`, records an `exception` event and is rethrown. `#[Observable]` expands into all three attributes.

Container registration never replaces the service. Proxies live under an alias:

```php
// illustrative — $container comes from your application or an earlier example
use KaririCode\Observability\Integration\ClassDiscoveryScanner;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;

$provider = new ObservabilityServiceProvider(['instrumentation' => ['classes' => [OrderService::class]]]);
$provider->register($container);
$provider->boot();

$container->get(OrderService::class);                                   // original, type-safe
$container->get(ClassDiscoveryScanner::proxyId(OrderService::class));   // 'observability.instrumented.App\OrderService'
```

Directory scanning takes a class-finder closure, for example from kariricode/class-discovery:

```php
// illustrative — a fragment of a larger file
'instrumentation' => ['scan_dirs' => ['src/'], 'discovery' => $attributeDiscovery->discover(...)]
```

### Type-safe decorators

When consumers depend on an interface, a generated decorator replaces the binding without breaking types (ADR-008):

```php
// illustrative — $instrumentor comes from your application or an earlier example
use KaririCode\Observability\Attribute\Handler\DecoratorFactory;

$decorators = new DecoratorFactory($instrumentor, cacheDirectory: '/var/cache/app/observability');
$orders = $decorators->decorate($orderService, OrderServiceInterface::class); // instanceof OrderServiceInterface

$decorators->warmUp([OrderServiceInterface::class => OrderService::class]); // deploy step, no generation at runtime
```

Through the provider, two keys bind the decorator:

```php
// illustrative — a fragment of a larger file
'instrumentation' => [
    'decorate'  => [OrderServiceInterface::class => OrderService::class],
    'cache_dir' => '/var/cache/app/observability',
]
```

`$container->get(OrderServiceInterface::class)` then returns the decorator; `OrderService` must resolve under its own class id.

**The generated class:**
- is `final`, implements only the interface and copies the implementation's signatures, so its default values keep applying;
- is written once (temp file + rename) and loaded with `require_once` — never `eval()`.

Keep the cache directory outside the web root and writable only by the deploy/runtime user.

**Rejected with 8205:** `static` return types, by-reference returns, instrumented methods with by-reference parameters, interface properties and anonymous implementations. A missing or unwritable cache directory raises 8206.

## Health checks

```php
// illustrative — $pdo comes from your application or an earlier example
use KaririCode\Observability\Core\HealthCheck\Check\DatabaseCheck;
use KaririCode\Observability\Core\HealthCheck\HealthChecker;
use KaririCode\Observability\Core\HealthCheck\HealthResult;

$health = new HealthChecker();
$health->register('database', new DatabaseCheck($pdo));
$health->register('queue', static fn (): HealthResult => $queue->ping() ? HealthResult::healthy() : HealthResult::unhealthy('no pong'));

$report = $health->run(); // HealthReport: $status (HealthStatus), $checks (name → HealthResult with durationMs)

http_response_code($report->isHealthy() ? 200 : 503);
echo json_encode([
    'status' => $report->status->name,
    'checks' => array_map(static fn (HealthResult $r): array => [
        'status' => $r->status->name, 'duration_ms' => $r->durationMs, // $r->message may name the host and user: log it
    ], $report->checks),
]);
```

**Rules:**
- A check that throws, or a callable that returns anything but a `HealthResult`, counts as `Unhealthy`.
- The report's status is derived from its checks.
- There is no `degraded` state, and the wire format belongs to your endpoint.

**Built-in checks:**
- `DatabaseCheck` — `SELECT 1`; tolerates drivers without `ATTR_TIMEOUT`, e.g. pgsql;
- `CacheCheck` — write → read → delete.

## Limits

- A failed export of spans or of `BufferedLogger` entries does not throw into the application, and the facade also catches what logging and metrics throw. Used directly, a `MetricRegistry` refuses a malformed name and a negative increment, and a wrong setting throws when the provider builds the service that reads it.
- A batch that fails its retries is dropped, and spans not yet exported are lost if the process dies without `Observability::shutdown()`, which long-running runtimes call from their own SIGTERM handling ([ADR-003](docs/adr/ADR-003-batched-export.md)).
- Metrics live in the memory of one process, and nothing shares them. Under PHP-FPM each request starts with an empty registry, and with several workers a scrape shows only the worker that answers. A file for node_exporter holds the metrics of the last process that wrote it.
- OTLP carries spans only, as JSON over HTTP: there is no gRPC, no protobuf, and no OTLP for metrics or logs. The profiles signal waits for OpenTelemetry ([ADR-019](docs/adr/ADR-019-profiles-signal-deferred.md)).
- Some settings have no effect: `maxLinks` of `SpanLimits`, since spans do not record links, and the new name, description, unit and temporality of a `MetricView`, which applies only its label filter. No exporter reports delta values.
- Spans are sent by the process that recorded them, when a batch is full and at shutdown: a slow collector costs up to `otlp_timeout_ms` for each attempt. Queue export moves that to a worker ([ADR-006](docs/adr/ADR-006-queue-export.md)).
- Queue payloads are signed only when you pass a `PayloadSigner` to both sides, and the worker unserializes what it reads. A batch that the worker cannot export is lost ([ADR-017](docs/adr/ADR-017-telemetry-integrity.md)).
- A tracer without an exporter keeps nothing ([ADR-003](docs/adr/ADR-003-batched-export.md)).
- The built-in export circuit breaker keeps no state across processes, so under PHP-FPM it starts again on every request ([ADR-005](docs/adr/ADR-005-circuit-breaking-export.md)).
- Redaction knows names and shapes: a secret under an unrelated name, with no known shape, is written. It does not look inside a `JsonSerializable` object: log an array of its data instead. `ApplicationLogHandler` hands an exception to your logger as it is, and a handler of your own gets it too: what they write of it is theirs to mask. Metric labels are not redacted; keep them to small, known sets ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).
- A check that throws leaves the message of its exception in the result, and `DatabaseCheck` and `CacheCheck` do the same with the driver's: do not show it on a public endpoint.

## Architecture

```text
Application ──► ObservabilityFacade (Contract\Observability) — fail-open
                  ├── Logger ─► processors ─► handlers            LoggerAdapter: PSR-3 view
                  ├── MetricRegistry ─► PrometheusExporter (scrape)
                  └── Tracer ────── ActiveSpans / SpanContext ──► ContextStorage (contract)
                        └── BatchExporter ─[RetryPolicy]─► [CircuitBreakingExporter] ─► exporter
```

`Tracer::flush()` exports finished spans and force-flushes the whole chain (ADR-003).

```text
src/
├── Attribute/       Traced, Metered, Logged, Observable, InstrumentedCallable, Handler/
├── Configuration/   SpanLimits, MetricView, TracerOptions, LogRate, BreakerThresholds, QueueWorkerOptions, ObservabilityConfigProvider
├── Contract/        13 interfaces (Observability, Tracer, Span, Exporter, Clock, TelemetryQueue, ...)
├── Core/            ObservabilityFacade, Telemetry, PackageVersion, SystemClock, FrozenClock, FiberContextStorage
│   ├── Exporter/    OtlpJson, Json, Prometheus (+ ExpositionWriter), Batch, AsyncBatch, Null, ExponentialBackoffPolicy, ExportRetrier
│   ├── HealthCheck/ HealthChecker, HealthResult, HealthReport, Check/
│   ├── Logging/     StructuredLogger, BufferedLogger, LoggerAdapter, Formatter/, Handler/, Processor/
│   ├── Metrics/     MetricRegistry, MetricSnapshot, Metric/, MetricDescriptor, Exemplar
│   ├── Middleware/  Tracing, Metrics, RequestId (PSR-15)
│   ├── Sampling/    AlwaysOn, AlwaysOff, TraceIdRatio, ParentBased
│   └── Tracing/     Tracer, Span, SpanOptions, NoopSpan, SpanContext, ActiveSpans, CurrentContext, ContextCarrier, IdGenerator, Propagator/
├── Enum/            SpanKind, SpanStatus, LogLevel, MetricType, CircuitState, ...
├── Event/           SpanStarted/SpanEnded/MetricRecorded/ExportCompleted events
├── Exception/       ObCode and 18 final classes, one per code, each on a contract family
├── Integration/     circuit breaker, rate limiter, queue export, worker and PayloadSigner, discovery, pipeline, events
├── Provider/        ObservabilityServiceProvider
└── ValueObject/     TraceId, RequestId, Resource, LogEntry, MetricPoint
```

## Ecosystem

Every integration point is a contract port, a local port or a typed closure. Each is optional, with a built-in fallback (ADR-012, ADR-013):

| Package | Port | Without it |
|---|---|---|
| runtime (Swoole, RoadRunner, FrankenPHP) | `ContextStorage` bound in the container | `FiberContextStorage` |
| dependency-injection | `BindableContainer`, `ServiceProvider` | factories called directly |
| circuit-breaker | `CircuitBreaker` | built-in breaker (`BreakerThresholds`) |
| rate-limiter | `RateLimiter` | token bucket (`LogRate`) |
| async-primitives or any policy | `RetryPolicy` | `ExponentialBackoffPolicy` |
| queue | `TelemetryQueue` (local port), `ContextCarrier` | in-memory buffer |
| class-discovery | finder closure | `instrumentation.classes` |
| configurator | `ConfigProvider`, reader closure | array config |
| logging (or any PSR-3 logger) | `ApplicationLogHandler`, `CurrentTraceparent` | `StreamHandler` |
| any figure another component keeps | `ObservableGauges` callbacks | — |
| any PSR-18 client | `HttpClientTransport` | PHP-stream transport |

```php
// illustrative — $otlp comes from your application or an earlier example
use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Configuration\QueueWorkerOptions;
use KaririCode\Observability\Contract\TelemetryQueue;
use KaririCode\Observability\Enum\CircuitState;
use KaririCode\Observability\Integration\CircuitBreakingExporter;
use KaririCode\Observability\Integration\PayloadSigner;
use KaririCode\Observability\Integration\QueueExporter;
use KaririCode\Observability\Integration\QueueWorker;

// Circuit breaker (ADR-005): a contract CircuitBreaker, or the built-in one
$exporter = new CircuitBreakingExporter($otlp, $circuitBreaker);
$exporter = new CircuitBreakingExporter($otlp, thresholds: new BreakerThresholds(failureThreshold: 5, cooldownSeconds: 30));
$exporter->state;               // CircuitState::Closed|Open|HalfOpen — null when a contract breaker decides
$exporter->consecutiveFailures; // public read, private write

// Queue export (ADR-006): the request enqueues, a worker exports
final class RedisTelemetryQueue implements TelemetryQueue
{
    public function __construct(private \Redis $redis) {}

    public function push(string $channel, string $payload): void { $this->redis->rPush($channel, $payload); }

    public function pop(string $channel): ?string { return $this->redis->lPop($channel) ?: null; }
}

$queue = new RedisTelemetryQueue($redis);
$signer = new PayloadSigner((string) getenv('OBSERVABILITY_QUEUE_KEY'));  // ≥ 32 bytes, never in code

$exporter = new QueueExporter($otlp, queue: $queue, signer: $signer);    // request side: serialize, sign, push
new QueueWorker($otlp, $queue, new QueueWorkerOptions(signer: $signer))   // worker side: verify, then unserialize
    ->run(static fn (): bool => $stopping);
```

### Logging of the application

The application keeps one log pipeline, kariricode/logging or any PSR-3 logger, and this package meets it through PSR-3, the W3C `traceparent` string and callbacks, never through its classes (§31, ADR-023):

```php
// illustrative — $container, $tracer, $registry, $fileHandler, a PSR-18 $client and a PSR-17 $psr17 come from your application
use KaririCode\Logging\Core\ChannelLogger;                  // kariricode/logging
use KaririCode\Logging\Core\Processor\TraceContextProcessor; // kariricode/logging
use KaririCode\Logging\Integration\ObservabilityBridge;      // kariricode/logging
use KaririCode\Logging\ValueObject\TraceContext;             // kariricode/logging
use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\Integration\CurrentTraceparent;
use KaririCode\Observability\Integration\ObservableGauges;
use KaririCode\Observability\Integration\HttpClientTransport;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use Psr\Log\LoggerInterface;

// The application's logs carry the trace and span of the request
$traceparent = new CurrentTraceparent($tracer);
$metered = new ObservabilityBridge($fileHandler);
$container->instance(LoggerInterface::class, new ChannelLogger(
    channel: 'app',
    handlers: [$metered],
    processors: [new TraceContextProcessor(traceProvider: static fn(): ?TraceContext => ($header = $traceparent()) === null ? null : TraceContext::fromTraceparent($header))],
));

// This package logs through the same channel instead of its own stream
new ObservabilityServiceProvider(['logging' => ['application_logger' => true]])->register($container);

// The logging pipeline's own figures become gauges at every scrape or export
$metrics = new ObservableGauges($registry, [
    'log_entries_total' => static fn(): int => $metered->snapshot()->entriesTotal,
    'log_entries_failed' => static fn(): int => $metered->snapshot()->entriesFailed,
]);

// OTLP leaves through the HTTP client the application configures
$otlp = new OtlpJsonExporter('https://otel.internal:4318/v1/traces')->withTransport(new HttpClientTransport($client, $psr17, $psr17)(...));
```

`ApplicationLogHandler` puts `trace_id` and `span_id` in the context of each entry, for PSR-3 loggers that do not know the trace; a handler you add yourself to a logger that stamps the trace, as the channel above does, can leave them out with `includeTraceFields: false`. With `logging.application_logger` on and no logger bound before `register()`, the logger fails with 8208. A gauge callback that throws is skipped and counted in `$skippedReads`. `HttpClientTransport` counts only a 2xx answer, and the client's own timeout applies.

### Processor pipeline

Markers and decorators implement the contract's `Processor`; call `process()`:

```php
// illustrative — $tracer comes from your application or an earlier example
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Integration\ProcessorPipeline\MetricsProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\ObservabilityProcessor;
use KaririCode\Observability\Integration\ProcessorPipeline\TracingProcessor;

$traced   = TracingProcessor::decorate($tracer, $emailValidator, 'validate.email');
$metered  = MetricsProcessor::decorate($metrics, $emailValidator, 'validate_email');
$observed = ObservabilityProcessor::decorate(new Telemetry($tracer, $metrics), $emailValidator, 'validate_email');

$result = $observed->process($input);
```

### Events, routing and configuration

| Class | Purpose |
|---|---|
| `ObservabilityEventPublisher` | dispatches `SpanStartedEvent`, `SpanEndedEvent` (with `SpanStatus`), `MetricRecordedEvent`, `ExportCompletedEvent` through any callable |
| `EventDispatcherBridge` | metrics and spans around event dispatch |
| `ObservabilityBridge` | request lifecycle hooks for routers without PSR-15 |
| `ObservabilityConfigProvider` | declares the `observability.*` defaults and types to kariricode/configurator (contract `ConfigProvider`) |
| `ConfiguratorBridge` | `createFromConfigReader($configurator->get(...))`, `providerFromConfigReader()`, `createFromConfig(array)` |

The provider wires none of the first three: your code calls their hooks where a span
ends, an event is dispatched or a request starts.

## Errors

Every exception extends the kariricode/exception base of one kariricode/contract family, so the edge maps it without knowing this package (ADR-021). Each code has its own final class (ADR-024): `$e->errorCode` is its `ObCode` case, `getCode()` its integer, and the message starts with `[OB_<code>]`. Messages never repeat the rejected value. Each named constructor states one rule and sets typed data that a handler reads instead of the message: `$setting`, `$interface`, `$implementation`, `$method`, `$metric`, `$serviceId`… (ADR-022).

```php
use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Exception\InvalidSamplingRatioException;
use KaririCode\Observability\Exception\ObCode;

try {
    new TraceIdRatioSampler(1.5);
} catch (InvalidSamplingRatioException $e) {
    assert($e->errorCode === ObCode::InvalidSamplingRatio);
    assert($e->getMessage() === '[OB_8203] Sampling ratio must be within [0.0, 1.0].');
}
```

| Code | Class (family) | Meaning |
|---|---|---|
| 8200 | `InvalidTraceIdException` (Validation) | trace ID not 32 lowercase hex characters, or all zero |
| 8201 | `InvalidSpanIdException` (Validation) | span ID not 16 lowercase hex characters, or all zero |
| 8203 | `InvalidSamplingRatioException` (Configuration) | sampling ratio outside [0.0, 1.0] |
| 8204 | `DiscoveryUnavailableException` (Configuration) | directory scan without a class finder |
| 8205 | `DecoratorUnsupportedException` (Configuration) | a signature a generated decorator cannot reproduce |
| 8206 | `DecoratorCacheUnwritableException` (Configuration) | decorator cache directory missing or not writable |
| 8207 | `ProviderNotRegisteredException` (Configuration) | `boot()` before `register()` |
| 8208 | `InvalidSettingException` (Configuration) | setting out of range or of the wrong type · unknown log level · application logger not bound |
| 8209 | `ContextSlotException` (Runtime) | value of another type stored in a context slot |
| 8210 | `ExportFailedException` (Runtime) | an exporter reported a failed export |
| 8214 | `ExportStreamUnavailableException` (Runtime) | export stream cannot be opened |
| 8215 | `RedactionRequiredException` (Configuration) | redaction disabled in production |
| 8216 | `InvalidSecurityEventException` (Validation) | security event type outside the vocabulary shape |
| 8220 | `InvalidMetricNameException` (Validation) | metric name outside the OpenMetrics grammar |
| 8221 | `NegativeIncrementException` (Validation) | negative increment on a counter |
| 8230 | `LogHandlerException` (Runtime) | log destination unavailable |
| 8241 | `ServiceTargetMissingException` (ContainerFailure) | instrumented service missing from the container |
| 8242 | `UnexpectedServiceTypeException` (ContainerFailure) | container entry of another type |

The codes come from the block 8200–8249 that [CODE-BLOCKS.md](https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md) of kariricode/exception assigns to this package under the prefix OB. Codes 8202, 8211–8213, 8222 and 8240 are retired.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | OB 8200–8249 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 143 public types tagged `@api` are covered: within 7.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). The 8 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

7.1.0 makes six exceptions. The first four are for security, and the others correct wrong results:

- An identifier that ends in a line break is refused, like one with any other character that is not allowed: a trace id (`InvalidTraceIdException`, 8200), a span id (`InvalidSpanIdException`, 8201), a metric name (`InvalidMetricNameException`, 8220) and the type of a `SecurityEvent` (`InvalidSecurityEventException`, 8216). `RequestId::fromHeader()` returns null for one. A `tracestate` with anything but printable ASCII and tabs, and a B3 parent id that is not 16 lowercase hexadecimal digits, are left out of the context. 7.0.0 took all of them. Trim an identifier that you read from a file ([ADR-002](docs/adr/ADR-002-w3c-trace-context.md)).
- `MetricsMiddleware` counts every method that is not one of HTTP as `_OTHER`; 7.0.0 gave each its own label. If you need them apart, such as those of WebDAV, count them in a middleware of your own ([ADR-014](docs/adr/ADR-014-psr-interoperability.md)).
- The redaction of log entries covers more. It masks the elements of an `ArrayObject`, an `ArrayIterator` or an `SplFixedArray`, and writes one with something to mask as an array. It replaces a text that one of your patterns cannot search by `[REDACTION_FAILED]`, and leaves out what a context holds beyond 10,000 items, counting every level. 7.0.0 wrote all of this. Write a pattern without the `u` modifier if your texts are not all UTF-8. The limit is fixed: log the part that you need of a larger array ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).
- `BufferedLogger` exports an entry as the wrapped logger wrote it, and none that a logger of this package drops or that is below its level. 7.0.0 exported every entry as you passed it. To export more than you log, lower the level of the wrapped logger and let its handler choose what to write ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).
- In a `MetricSnapshot`, the key of a series with `,` or `=` in a label is escaped and in square brackets, as in `requests[a=b%2Cc]`. In 7.0.0 it was `requests{a=b,c}`, and two such series could have one key and be added up. Find a series by its `labels`, not by its key ([ADR-026](docs/adr/ADR-026-a-name-made-of-parts-stands-for-one-thing.md)).
- `FileHandler::rotate()` deletes only the files that the handler names for that channel. In 7.0.0, `rotate('app')` also deleted the old files of a channel such as `app-http`. Call it once for each channel ([ADR-026](docs/adr/ADR-026-a-name-made-of-parts-stands-for-one-thing.md)).

7.2.0 makes two more, to correct wrong results:

- The exporter of a `BufferedLogger` receives the data of the objects in a context, not the objects, and what an exception says, not the exception. An exporter of your own that reads `$entry->context['exception']` as a `Throwable` has to read the array, or be a handler of the logger instead ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).
- An `ArrayObject` or `ArrayIterator` with list keys and something to mask is an `ArrayObject` of its masked elements after the redaction, and a JSON object as when nothing is masked. 7.1.0 made it an array, and a JSON list ([ADR-025](docs/adr/ADR-025-one-redaction-for-logs-and-spans.md)).

Those of 7.1.0 did not wait for 8.0, because until then one log entry could take the memory of a process or hold what redaction should mask, the number of series had no limit, and two series or two channels could be taken for one.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), with
the configs committed at the root. Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run:

```bash
composer install         # the runtime dependencies, from composer.lock
kcode init               # the toolchain pinned in devkit.php, into .kcode/ (ADR-020)
composer check           # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security        # validate, audit of both locks, secret scan, fail-closed group
composer sbom            # CycloneDX 1.5 from composer.lock
composer perf-cachegrind # the lane's instructions, with OPcache and with JIT, where Valgrind is installed (ADR-022)
composer bench           # times of the main operations on your machine
```

[SPEC-001 §15](docs/spec/SPEC-001-observability.md#15-verification-measured-2026-11-27-php-8428-kariricode-devkit-122)
has times measured with `composer bench`, and how far to trust them.

## Documentation

- [Index of all documents](docs/README.md), with the decision records
- [SPEC-001](docs/spec/SPEC-001-observability.md): contracts, configuration and behaviour
- [ASVS V16 map](docs/security/ASVS-5.0-V16-MAP.md): security logging, requirement by requirement

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/observability/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
