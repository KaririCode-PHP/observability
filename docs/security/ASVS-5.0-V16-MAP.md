# ASVS 5.0 Level 2 — V16 Security Logging and Error Handling

**Scope:** what kariricode/observability provides for each Level 2 requirement of ASVS 5.0 chapter V16. The requirement texts are summarized here; the authoritative wording is in the OWASP ASVS repository, `5.0/en/0x25-V16-Security-Logging-and-Error-Handling.md`, checked on 2026-10-01.

**Other chapters:** V1, V2, V11, V13 and V15 are mapped in [SECURITY.md](../../SECURITY.md#asvs-50-requirement-map) (2026-12-07).

**Reading the status column:**

| Status | Meaning |
|---|---|
| Met | The package satisfies the requirement itself. |
| Supported | The package provides the means; the application or the deployment completes the requirement. |
| Partial | Part of the requirement is met; the gap is named. |
| Out of scope | The requirement concerns the deployment or the storage, not a library. |

## V16.1 Security logging documentation

| Req. | Summary | Status | How |
|---|---|---|---|
| 16.1.1 | An inventory of logging per layer: events, formats, storage, use, access control, retention | Supported | The [inventory input](#log-inventory-input) below covers this package; the application owns the full inventory |

## V16.2 General logging

| Req. | Summary | Status | How |
|---|---|---|---|
| 16.2.1 | Each entry has when, where, who and what | Supported | when: Clock timestamp; where: hostname, PID, service resource, channel; what: message or vocabulary event. Who: the caller passes the user ID to `SecurityEvent`, since the package cannot know the actor |
| 16.2.2 | Synchronized time sources; UTC or an explicit offset | Met for timestamps | JSON output renders UTC with `Z`; OTLP uses epoch nanoseconds. Clock synchronization (NTP) belongs to the host |
| 16.2.3 | Logs go only to documented destinations | Supported | Nothing is sent unless configured. Defaults are `StreamHandler` (`php://stderr`) and `NullExporter` for spans |
| 16.2.4 | A common format the log processor can read and correlate | Met | NDJSON, OTLP/HTTP JSON, Prometheus/OpenMetrics; `trace.id` and `span.id` on each line written inside a span, and `request_id` in its context after `RequestIdMiddleware`; security events use the OWASP Logging Vocabulary |
| 16.2.5 | Sensitive data logged according to its protection level | Met for built-in categories | `RedactionProcessor` masks e-mails, CPF, CNPJ, card numbers, tokens and API keys. It cannot be disabled in production (8215). It does not look inside `JsonSerializable` objects, exceptions and dates. Exception messages never carry rejected values (E-047). Application-specific data needs its own patterns |

## V16.3 Security events

| Req. | Summary | Status | How |
|---|---|---|---|
| 16.3.1 | All authentication operations, success and failure | Supported | `SecurityEvent::authnLoginSuccess()` / `authnLoginFail()` through `SecurityEventRecorder` (ADR-018); the authenticating component must call it |
| 16.3.2 | Failed authorization attempts | Supported | `SecurityEvent::authzFail()`; the authorizing component must call it |
| 16.3.3 | Documented security events and attempts to bypass controls | Supported | Any vocabulary event through `new SecurityEvent(...)`. With a recorder configured, the package reports its own refusals: a replaced `X-Request-ID` (`input_validation_fail`) and a queue envelope that fails its signature check (`crypt_decrypt_fail`) |
| 16.3.4 | Unexpected errors and security control failures | Partial | Instrumentation failures at boot are logged. Export failures are absorbed by design (ADR-003) and only counted by `AsyncBatchExporter` |

## V16.4 Log protection

| Req. | Summary | Status | How |
|---|---|---|---|
| 16.4.1 | Logging components encode data to prevent log injection | Met | JSON encoding of every field; `X-Request-ID` accepted only as `[A-Za-z0-9._-]{1,128}`; separators and control characters removed from vocabulary arguments |
| 16.4.2 | Logs protected from unauthorized access and modification | Out of scope | Storage permissions and immutability belong to the deployment |
| 16.4.3 | Logs sent securely to a logically separate system | Supported | OTLP exporter, `stderr` collected by the platform, signed queue export (ADR-017); transport security comes from the endpoint configuration |

## V16.5 Error handling

| Req. | Summary | Status | How |
|---|---|---|---|
| 16.5.1 | Generic messages to consumers; no internals | Supported | The package renders nothing to clients: middleware rethrows, and span status keeps only the exception class |
| 16.5.2 | Operate securely when external resources fail | Met | Fail-open telemetry, circuit breaker, retry policy, queue fallback (ADR-003, ADR-005, ADR-013) |
| 16.5.3 | Fail securely; no fail-open on validation | Met | Configuration errors fail at construction; signature checks fail closed; fail-open applies only to telemetry delivery, which is not a security decision |

16.5.4 (Level 3) is not claimed.

## Log inventory input

What this package can emit, for the application's 16.1.1 inventory:

| Signal | Producer | Format | Default destination | Contains |
|---|---|---|---|---|
| Logs | `StructuredLogger` handlers | NDJSON (`JsonFormatter`) | `php://stderr` | level, message, context (redacted; hostname, PID and `request_id` are in it), timestamp (UTC), channel, `trace.id`, `span.id` |
| Security events | `SecurityEventRecorder` | NDJSON, channel `security` | same as logs | vocabulary event, level, description, `request_id`, trace IDs; never rate limited |
| Traces | `Tracer` → exporters | OTLP/HTTP JSON | none (`NullExporter`) until configured | span names, attributes, events, status (exception class only) |
| Core\Metrics | `MetricRegistry` → `PrometheusExporter` | Prometheus text 0.0.4 / OpenMetrics 1.0 | pull endpoint provided by the application | names, label sets (route, method, status; never raw paths), values |
| Queue payloads | `QueueExporter` | PHP `serialize()`, optionally HMAC-signed | the configured `TelemetryQueue` | ended spans |

Retention, access control and use are decided by the deployment and belong in the application's inventory.
