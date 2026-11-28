# ADR-010: Epoch Timestamps and Standard Exposition Formats

**Status:** Accepted
**Date:** 2026-09-29
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Three defects made exported telemetry unusable even when the pipeline worked:

1. `SystemClock::nanotime()` returned `hrtime(true)`, whose origin is arbitrary (usually boot). OTLP defines `start_time_unix_nano` as nanoseconds since the Unix epoch, so spans appeared near 1970.
2. `MetricRegistry` accepts dotted names (`http.server.requests`), which Prometheus text format 0.0.4 rejects.
3. Exemplars were appended to 0.0.4 sample lines. Exemplars exist only in OpenMetrics; one such line makes the whole scrape fail.

## Decision

- `SystemClock` reads the wall clock once (microsecond precision) and adds the `hrtime()` delta: epoch nanoseconds that never go backwards.
- `PrometheusExporter` renders two formats:
  - Prometheus text 0.0.4 (default): names sanitized to `[a-zA-Z_:][a-zA-Z0-9_:]*` and label names to `[a-zA-Z_][a-zA-Z0-9_]*`; no exemplars, no `# UNIT`.
  - OpenMetrics 1.0 (`openMetrics: true`): counter families without `_total` and samples with it, exemplars, `# UNIT` only when the family name ends with the unit, and the mandatory `# EOF`.
  - `contentType()` returns the media type to serve for content negotiation.
- `OtlpJsonExporter` treats only 2xx as success and reads the status line with `http_get_last_response_headers()` (PHP 8.4).
- Metric labels are sorted before storage, so exposition order does not depend on call order.

## Consequences

- Traces land at the right time in Jaeger/Tempo; durations are unchanged.
- Existing dashboards must use the sanitized names (`http_server_requests`).
- Exemplars require the OpenMetrics mode.

## ARFA 1.3

- **P4:** the in-memory model stays format-neutral; exporters own the wire rules.
- **P5:** telemetry is consumable by standard backends.

## References

- OTLP trace proto — `start_time_unix_nano`: https://github.com/open-telemetry/opentelemetry-proto
- Prometheus exposition formats: https://prometheus.io/docs/instrumenting/exposition_formats/
- OpenMetrics 1.0: https://github.com/prometheus/OpenMetrics/blob/main/specification/OpenMetrics.md
- OpenTelemetry → Prometheus compatibility: https://opentelemetry.io/docs/specs/otel/compatibility/prometheus_and_openmetrics/
- PHP RFC: http_get_last_response_headers() (PHP 8.4)
