# REVIEW-003: Spec V4.3.3 and contract 2.11 alignment

**Date:** 2026-10-01
**Scope:**
- the audit of this package against Spec V4.3.3, kariricode/contract 2.9–2.11 and the ecosystem chats (Spec, Contract, Queue, Pipeline, Router/Http, Console, Cache, I18n);
- the third pass that followed (P0 tooling, P1 contract alignment).

**Method:** every row cites a test, a command or a measurement on this tree (PHP 8.4.23 CLI, no opcache, no coverage driver).

## Findings

| # | Sev. | Finding | Status | Evidence |
|---|---|---|---|---|
| 1 | P0 | Contract and G4 metadata were wrong: `kariricode/contract ^4.0` (the contract stays on 2.x), `extra.arfa` in the old format, no ASVS level, spec V4.0 | Fixed | `^2.11`; `testComposerDeclaresConformanceLevelOne` |
| 2 | P0 | Request context in static properties (`StaticContextStorage`, `ContextPropagation`); tracer span stack shared by concurrent fibers | Fixed | ADR-012; `testNoMutableStaticState`; `testConcurrentFibersSharingOneTracerKeepTheirOwnParents` |
| 3 | P0 | No complexity, mutation, security or SBOM tooling; `composer.lock` ignored | Fixed (lock blocked) | ADR-015; `tools/`; `.github/workflows/ci.yml` |
| 4 | P1 | Duck typing in eight files, and a limiter method (`tryAcquire`) that rate-limiter 4.0.0 does not have | Fixed | ADR-013; `testNoDuckTyping` |
| 5 | P1 | Exceptions without contract families; codes 8250–8253 outside the registry block | Fixed | ADR-012; `testEachExceptionImplementsExactlyOneContractFamily` |
| 6 | P1 | Messages echoing rejected values (trace IDs, stream URI, metric values) — E-047 | Fixed | `testMessagesNeverEchoARejectedValue` |
| 7 | P1 | Logger not PSR-3; array-and-callable middleware instead of PSR-15; `Clock` not PSR-20 | Fixed | ADR-014; `PsrLoggerTest`, `MiddlewareTest` |
| 8 | P1 | Direct time and randomness calls (about 35 and 11) | Fixed (P2 round) | `Clock`/`Randomizer` injected everywhere; only `SystemClock`, the default sleeper and temporary file names call PHP directly |
| 9 | P1 | `X-Request-ID` copied from the client into every log line unvalidated | Fixed (found in this pass) | `RequestId` accepts `[A-Za-z0-9._-]{1,128}`; `testRequestIdMiddlewareReplacesAnIdThatCouldInjectLogLines` |
| 10 | P1 | README and SPEC promised a per-metric cardinality guard (8222) that no code implements | Fixed in docs (found in this pass) | cardinality is controlled with `MetricView`; 8222 retired |
| 11 | P2 | Docblock elements C2–C5 missing on most classes | Open | QD-V433 §3 |
| 12 | P2 | Methods over the §13 budgets | Fixed (P2 round) | ADR-016; baseline empty |
| 13 | P2 | `MetricCollector::collect()` returns an array shape (§18) | Fixed (P2 round) | `MetricSnapshot` of clones; `testCollectReturnsASnapshotThatLaterWritesDoNotChange` |
| 14 | P2 | No profiles signal (E-038); no property-based tests; MSI unmeasured | Partly fixed | 9 seeded properties (`tests/Unit/Property`); profiles and MSI open |
| 15 | P2 | Queue payloads unsigned; no security events; redaction can be disabled | Partly fixed | ADR-017: `PayloadSigner`, redaction mandatory in production (8215); security events open |
| 16 | P3 | Stray directories `tests/Unit/{Sampling,...}` in the previous tarball | Fixed | removed |

## Performance trade-off

Keeping the active-span stack per execution context costs time. A sampled span start + end went from 3.58 µs to 5.94 µs, then to 5.19 µs after removing redundant storage reads, the closure in the common LIFO pop, and a hex-level zero check. All figures are medians on the same host; the final run for the release tables measured 5.31 µs, and a run after the P2 round measured 4.11 µs. Load on this host moves every figure by up to a quarter, so the comparison that holds is relative: a span costs about 5× a counter increment in the same run, against 3.5× before.

The remaining cost is about 1.6 µs per span. Measured parts:
- one storage read (0.14 µs) and one write (0.15 µs);
- the immutable stack update (0.48 µs for push plus pop).

A mutable per-context stack would save about 1 µs. It was rejected because runtimes that copy context into child coroutines would share one mutable stack (ADR-012).

## P2 round (same day)

After the alignment, every finding the tools could measure was fixed:

- **Complexity.** The 14 breaches went with three parameter objects (`Telemetry`, `TracerOptions`, `SpanOptions`) and method extraction.
- **Snapshot.** `collect()` returns a typed snapshot.
- **Time.** The last direct time reads moved behind `Clock`.
- **Property-based tests.** A seeded suite went in. It found no defect: the round trips, the escaping, the monotonicity of ratio sampling and the MAC check held over 1,800 generated inputs.
- **Security.** Queue payloads can be signed (HMAC-SHA-256, checked before `unserialize()`), and the provider refuses to disable redaction in production.

The numbers below are from after this round.

## Security round (same day)

- **Mutation testing** was measured for the first time, with PHP 8.4.26, pcov and Infection 0.35.5.
  - Per-directory runs give a covered-code MSI between 65 % and 77 %, so the §19 gate is red.
  - Eight characterization and boundary test files written for the weakest areas raised one group from 70 % to 77 %.
  - A run over all of `src` did not finish within the session.
- **Security events.** ASVS 5.0 V16 is mapped with verified requirement IDs. Security events now exist in the OWASP vocabulary (ADR-018), and the package's own refusals are reported through them.
- **Signing keys** can be rotated.
- **Profiles** are deferred with a dated status check (ADR-019).

## Mutation round (same day)

Infection now runs per path group with absolute paths, under a configuration kept next to the harness. Six disjoint groups cover every file of `src`.

| Group | Before | After |
|---|---|---|
| Processor pipeline | 65.52 % | 100 % |
| Metrics | 79.07 % | 95.35 % |
| Health checks and logging | 59.81 % | 88.37 % |

The new tests pin exact outputs:
- durations under a stepping clock;
- names derived from processor classes;
- span attributes;
- canonical series keys and cloned snapshots;
- the JSON line, fingerprints and failure messages.

The total for all of `src` is 83.20 % (2172 mutants: 1793 killed, 4 timed out, 10 errors, 365 escaped). `logging.stream` was added so that provider tests never write to `stderr`.

## Verification

| Check | Result |
|---|---|
| PHPUnit | 463 tests, 8815 assertions, all pass (conformance: 24; property suite: 9 × 200 runs); line coverage 84.68 % (1597/1886), methods 79.84 %, classes 69.09 % |
| PHPStan level max, src + tests | 0 errors |
| Psalm level 1 | 0 errors, 2 written exemptions |
| PHP-CS-Fixer, PER-CS 3.0 | 0 of 213 files to fix |
| Complexity gate | 0 breaches, empty baseline |
| Secret scan | clean; a planted AWS key is detected |
| SBOM | CycloneDX 1.5 generated from a harness lock (7 components) |
| Infection | MSI 83.20 % (2172 mutants: 1793 killed, 4 timed out, 10 errors, 365 escaped) over six path groups covering `src` |

## Limits of this review

- The contract 2.9–2.11 types come from a stub built from the contract SPEC text, not from a published release. A signature drift would surface only when 2.11 is tagged.
- The complexity figures approximate PHPMD and SonarSource; they are measured on the AST by `tools/complexity.php`.
