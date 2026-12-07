# QD-V433-COMPLIANCE: kariricode/observability 4.0.0

- **Status: PASS** (automated gates, G2 and §30 included; G3 pending, §9)
- **Date:** 2026-11-27
- **Component:** kariricode/observability 4.0.0; kariricode/contract ^2.11 (2.12.1 locked, 2.11.0 lowest); kariricode/exception 2.0.2
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1; OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally and in CI: run
[46093925263](https://github.com/KaririCode-PHP/observability/actions/runs/46093925263)
passed the gates on PHP 8.4 and the suites on PHP 8.5 with the lowest
dependencies, at `4027407`. The status turns FAIL if a gate fails. PASS
covers the automated gates (G1, G2, G4, G5, G6). G3 needs a second
reviewer (§9), so production readiness (§29.3) is not claimed. No score
is assigned (E-006).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

Documentation and call sites amended 2026-12-06: every type docblock of
`src` carries the five comment elements of §17 and every call with three
or more arguments names them (§30); `ArfaConformanceTest` checks both, so
G2 and §30 are met. Writing the docblocks against the code corrected five
that described behaviour the code does not have (handlers that never
throw, rotation on write, unsigned queue payloads, views that rename, a
logger that only buffers) and found three defects, now items 7–9 of §9. The suites, conformance,
PHPStan, Psalm, style, complexity and the secret scan were re-run on
2026-12-06 with the results below; the other rows are unchanged, as the
source changes are comments and argument names.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-27 (§2). CI reported the same tests and the
same MSI: of its 1,786 detected mutants, it classed 65 as syntax errors and
33 as errors, where the local run counted them as killed.

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass | 470 tests, 9,739 assertions: unit 436, integration 3, conformance 31 | pass |
| Conformance | `composer test-conformance` | all pass | 31 tests (`ArfaConformanceTest` 28, `CodeBlockRegistryTest` 3), 1,521 assertions | pass |
| PHPStan | `composer phpstan` | level max on `src`, `tests`, `tools` and `benchmarks`, no baseline | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; two written exemptions (§6); 99.50 % of types inferred | pass |
| Coding standard | `composer cs-check` | PER-CS (§7, E-045) | 0 of 214 files to fix with `@PER-CS3.0` and `@PHP84Migration` | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 per method of `src`, `tests`, `tools` and `benchmarks` (§13) | 553 methods; empty baseline; 0 cognitive findings; soft budget: `ObservabilityServiceProvider` 19, `MetricRegistry`, `BufferedLogger` and `StructuredLogger` 12 public methods (10), reported only | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 | 2,149 mutants: 1,772 killed, 5 timed out, 9 errors, 363 escaped, 0 not covered; MSI 83.11 %, covered-code MSI 83.11 %; mutation code coverage 100 % | pass |
| Security | `composer security` | valid manifest, no advisory, no secret, fail-closed suite green | manifest valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test 1 of 1); `fail-closed` group 8 tests, 416 assertions | pass |

The suites also pass against the lowest versions the constraints allow
(`composer update --prefer-lowest`: kariricode/contract 2.11.0, psr/log
3.0.0, psr/http-factory 1.1.0, nyholm/psr7 1.8.2), on PHP 8.4 locally; CI
runs them on PHP 8.5.

Coverage with PCOV, suites `unit` and `integration`: lines 84.78 %
(1610/1899), methods 80.24 % (402/501), classes 69.37 % (77/111).

`composer sbom` wrote a CycloneDX 1.5 document with 7 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2, psr/clock 1.0.0,
psr/http-message 2.0, psr/http-server-handler 1.0.2,
psr/http-server-middleware 1.0.2, psr/log 3.0.2) and 117 development
components marked `excluded`.

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV 1.0.12 |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-020): PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` with the runtime and the two development packages, resolved from Packagist with a clean Composer home |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` OB 8200–8249 |
| Error codes | `ObCode`, 18 codes in 8200–8249, prefix OB; CODE-BLOCKS.md row claimed, released when 4.0.0 is tagged (ADR-021) |

## 3. Spec V4.3.3 Rules

| Rule | Status | Evidence |
|---|---|---|
| §8.4 exception families and code block | pass | every exception extends a kariricode/exception base with one contract family and passes an `ObCode` case (`testEachExceptionExtendsAKaririCodeExceptionBaseAndTakesItsCodeFromObCode`, `CodeBlockRegistryTest`) |
| §12 no mutable static or global state | pass | `testNoMutableStaticState`; trace context in `ContextStorage` (ADR-012); fiber-isolation test |
| §13 complexity budgets | pass | §1; soft warning only for public-method counts |
| §17 documentation elements | pass | §4; `testDocblocksMeetTheFiveCommentCriteria` |
| §18 arrays as domain return types | pass | `MetricCollector::collect()` returns `MetricSnapshot`; middleware returns PSR-7 |
| §19.2 injectable time and randomness | pass | `Clock` and `Randomizer` everywhere; direct calls remain only in `SystemClock`, the default sleeper and temporary file names |
| §19 property-based tests, MSI ≥ 80 | pass | 9 seeded properties × 200 runs; MSI 83.11 % over all of `src` in one run |
| §23.4 authenticated serialized payloads | pass (opt-in) | `PayloadSigner`, `PayloadSigningTest`, property `testSignedEnvelopesVerifyAndAnySingleByteChangeIsRejected` |
| §26 / E-047 error messages | pass | `testMessagesNeverEchoARejectedValue` |
| §30 named arguments at three or more parameters | pass | 162 calls in `src` pass three or more arguments, all named (sprintf-style calls exempt); `testCallsWithThreeOrMoreArgumentsNameThem` |
| §31 coupling only through contract and PSR | pass | `testNoDuckTyping`; the runtime requires kariricode/contract, kariricode/exception and PSR packages only |
| §32 lock, SBOM, pinned CI, signed tags | pass, tags pending | lock committed; SBOM; actions pinned by SHA; kcode pinned by version and SHA-256; tags are signed at release |
| E-001 … E-009, E-040, E-044 | pass | conformance suite; E-003 exempts the code table `ObCode` only |
| E-045 / E-046 PER-CS 3.1 | partial | fixer 3.95 has no 3.1 set; `@PER-CS3.0` is used and the E-046 rules hold |

## 4. Documentation Coverage (§17, gate G2)

Type docblocks of the 131 files in `src`, checked by
`testDocblocksMeetTheFiveCommentCriteria`: a summary that states a role
(C1) and the markers `Preconditions:` and `Thread-safety:` (C2),
`Side effects:` (C3), `Example` (C4) and `References:` (C5).

| Element | Files |
|---|---|
| C1 domain role | 131 / 131 |
| C2 preconditions and thread-safety | 131 / 131 |
| C3 side effects | 131 / 131 |
| C4 example | 131 / 131 |
| C5 references | 131 / 131 |

On 2026-11-27 the counts were C2 9, C3 23, C4 47 and C5 43. The markers
prove presence, not quality: the content was written against the code,
and a reviewer still judges it (G3).

## 5. Complexity Baseline

Empty. The 14 breaches measured on 2026-10-01 were fixed with parameter
objects and method extraction (ADR-016).

## 6. Psalm Exemptions

1. `MixedAssignment`: `mixed` is the honest type at
   `BindableContainer::get()`, PSR-7 request attributes, results of
   instrumented callables and configuration readers (21 sites when the
   exemption is removed); every use must still narrow the value.
2. `PropertyNotSetInConstructor` for eight virtual (get-only) properties
   that Psalm 6 reports as uninitialized.

## 7. Errata Notes

- **E-003.** `ObCode` is backed because kariricode/exception's `ErrorCode`
  extends `\BackedEnum`; every other enum is pure.
- **E-045.** PER-CS 3.0 rules, as above.

## 8. ARFA 1.3 Principles (Level 1)

| Principle | Status | Where |
|---|---|---|
| P1 Immutable State | partial by design | value objects, events, settings and `ActiveSpans` are `final readonly`; spans, accumulators and breakers are mutable by nature |
| P2 Reactive Flow | not claimed | level 1 component |
| P3 Adaptive Context | pass | contract `ContextStorage`, per fiber by default, runtime storage when bound |
| P4 Protocol Agnosticism | pass | wire formats in exporters; HTTP only behind PSR-15 middleware |
| P5 Continuous Observability | partial | logs, metrics and traces; profiles deferred until OpenTelemetry Profiles leaves alpha, with trace correlation available now (ADR-019) |

## 9. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G2: docblock elements C2–C5 on the older classes (§4) | closed 2026-12-06: 131 of 131, checked by the conformance suite |
| 2 | §30: 113 calls without named arguments | closed 2026-12-06: every call named, checked by the conformance suite |
| 3 | G3: independent review for P0 findings | a second reviewer signs off |
| 4 | §19: MSI headroom is 3 points; most escaped mutants sit in `ObservabilityServiceProvider`, `DecoratorFactory`, `InstrumentedCallable` and `PrometheusExporter` | tests raise the MSI, or the gate fails first |
| 5 | G6: ASVS chapters other than V16 (V11 cryptography, V13 configuration); resolved on 2026-12-07: SECURITY.md maps V1, V2, V11, V13 and V15 | — |
| 6 | P5: profiles signal | OpenTelemetry Profiles reaches beta (ADR-019) |
| 7 | `#[Metered(buckets: …)]` is not applied, and MetricRegistry's default buckets are the Prometheus ones, in seconds, while the instrumentation records `_duration_ms` in milliseconds: those histograms fill `+Inf` | histogram boundaries follow the recorded unit (per-metric buckets, or millisecond defaults for the `_ms` instruments) |
| 8 | MetricView declares rename, description, unit and temporality, but MetricRegistry applies only its label filter | the fields are applied in a 4.x release; 4.0.0 ships with them declared, so removing them now takes a major version |
| 9 | CacheCheck and DatabaseCheck put the driver's exception message (host, user) in the health result | the result carries a fixed message and the detail goes to the log |
