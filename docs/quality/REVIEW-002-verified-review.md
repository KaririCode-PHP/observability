# REVIEW-002: Verified Deep Review

**Date:** 2026-09-29 (two passes on the same day)
**Supersedes:** REVIEW-001 (static-only)
**Method:** static PHP 8.4.23 CLI, PHPUnit 11.5, PHPStan 2 (level max), Psalm 6.19 (level 1), PHP-CS-Fixer 3.95, `kariricode/contract` 2.8.6 from Packagist mapped by a local autoloader. Every finding was reproduced or covered by a test before being marked fixed.

## 1. Baseline vs final

| Metric | Baseline (delivered tarball) | Final |
|---|---|---|
| PHPUnit | did not start (duplicate class) | 341 tests, 3123 assertions — 0 failures, 0 errors, 0 deprecations, 0 risky |
| PHPStan level max | invalid config; 221 errors once fixed | 0 errors |
| Psalm level 1 | never run; 198 issues on first run | no errors (2 documented exemptions) |
| PHP-CS-Fixer | never run; 79 files | 0 of 162 files to fix |

## 2. Runtime defects fixed

| # | Defect | Covered by |
|---|---|---|
| 1 | Provider exported every span to `NullExporter` | `ProviderExportWiringTest` |
| 2 | Final partial batch discarded in `BatchExporter` | `TracerExportPipelineTest` |
| 3 | OTLP timestamps from `hrtime()` (near 1970) | `SystemClockTest` |
| 4 | Log timestamps from `hrtime()` rendered near 1970; `Z` suffix on local time | `JsonFormatterTimestampTest` |
| 5 | Prometheus dotted names and exemplars in text 0.0.4 → failed scrape | `PrometheusExpositionTest` |
| 6 | Proxies registered in place of typed services → `TypeError` | `ClassDiscoveryScannerTest` |
| 7 | Sticky root trace ID merged traces in workers | `TracerExportPipelineTest` |
| 8 | Tracer without exporter retained every span | `TracerImpl::onSpanEnd` |
| 9 | Exporter exceptions escaped `Span::end()` | `TracerExportPipelineTest` |
| 10 | SIGTERM/SIGINT handlers calling `exit(0)` | ADR-003 |
| 11 | `QueueExporter` JSON-encoded spans (state lost) | `QueueExporterTest` |
| 12 | Invalid metric names for anonymous pipeline processors | `PipelineProcessorsTest` |
| 13 | OTLP success judged by the first status line (wrong after redirects) | review; Psalm finding |
| 14 | `SamplingProcessor` map grew with every distinct message | `SamplingProcessorBoundTest` |
| 15 | `DatabaseCheck` reported a healthy PostgreSQL as unreachable | review |

## 3. Specification and design fixes

`fromArray` (E-004); 16 non-final readonly classes (E-006); vague `ObservabilityManager`; magic accessors on the proxy; string span status; dead `Traced::$errorStatus`; unsorted labels; broken markers; several classes per test file; doc-comment PHPUnit metadata; health report as an array of strings (now `HealthReport` + `HealthStatus`); accessor methods on span data (now properties, ADR-011); circuit breaker without an injectable clock; 131 methods without `#[\Override]`; `__invoke` duplicating `check()` on health checks.

## 4. Added

Generated, type-safe decorators for interface-typed services (ADR-008); micro-benchmarks; Psalm and CS configuration with written rationale.

## 5. Process notes

- REVIEW-001 stated that the 295 tests were compatible and that the `scan_dirs` boot path worked. Neither was true; it was written without executing PHP.
- Part of the first-pass source fixes came from an interrupted session whose log was lost; they were re-reviewed against a diff of the last delivered tarball and verified by the same suites.
- The deprecated `ContextPropagation` facade had no test; a refactor broke it and only PHPStan noticed. It now has one.

## 6. Open items

1. External: publish `kariricode/contract ^4.0`, or relax the constraint — the code uses only `Processor`, which 2.8.6 provides.
2. Wiring `DecoratorFactory::warmUp()` into the DependencyInjection compiler belongs to that package.
