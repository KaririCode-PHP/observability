# QD-V433: Compliance Report — KaririCode\Observability

**Revision:** 2026-10-01 (third pass: Spec V4.3.3 and kariricode/contract 2.11, then the P2 round — ADR-016, ADR-017 — the security round — ADR-018, ADR-019, ASVS map — and the mutation round)
**Declared:** ARFA 1.3 Level 1 · ASVS 5.0 Level 2 · Spec 4.3.3 (`composer.json` → `extra.kariricode`)
**Evidence rule:** every "Pass" is backed by a command run on this tree or by a named test. "Not measured" means the environment could not run the check; it is not a pass.

## 1. Release gates (Spec V4.3.3 §29)

| Gate | Command | Result |
|---|---|---|
| G1 test | `composer test` | 463 tests, 8815 assertions — 0 failures, 0 errors; line coverage 84.68 % (1597/1886), methods 79.84 %, classes 69.09 % (PHP 8.4.26 + pcov) |
| G1 test-conformance | `composer test-conformance` | 24 tests — pass |
| G1 phpstan | `composer phpstan` (level max, src + tests) | 0 errors |
| G1 psalm | `composer psalm` (level 1, src) | 0 errors; 2 written exemptions (§5) |
| G1 cs-check | `composer cs-check` | 0 of 213 files to fix |
| G1 complexity | `composer complexity` | 0 failures; baseline empty (14 breaches fixed, ADR-016) |
| G1 infection | `composer infection` | **Pass — MSI 83.20 % (2172 mutants: 1793 killed, 4 timed out, 10 errors, 365 escaped).** Measured as six disjoint path groups that together cover every file of `src` (Infection 0.35.5, PHP 8.4.26 + pcov, covering tests only). One run over all of `src` did not fit the session on one CPU; CI runs it whole |
| G1 security | `composer security` | secret scan clean; `composer audit --locked` **blocked** (no lock file, §6) |
| G2 documentation 5/5 | docblock elements C1–C5 (§17) | **Fail** — §3 |
| G4 metadata | `testComposerDeclaresConformanceLevelOne` | Pass — `arfa`, `asvs`, `spec` declared |
| G6 security | review | **Partial** — ASVS 5.0 V16 mapped (`docs/security/ASVS-5.0-V16-MAP.md`); security events in the OWASP vocabulary; E-047 messages, validated request IDs, signed queue payloads with key rotation, redaction mandatory in production, no secrets. Other ASVS chapters are not mapped yet |

## 2. Spec V4.3.3 rules

| Rule | Status | Evidence |
|---|---|---|
| §12 no mutable static or global state | Pass | `testNoMutableStaticState`; trace context in `ContextStorage` (ADR-012); fiber-isolation test |
| §13 complexity budgets | Pass | 0 breaches; soft warning only for public-method counts |
| §17 documentation elements | Fail | §3 |
| §18 arrays as domain return types | Pass | `MetricCollector::collect()` returns `MetricSnapshot`; middleware returns PSR-7 |
| §19.2 injectable time and randomness | Pass | `Clock` and `Randomizer` everywhere; direct calls remain only in `SystemClock`, the default sleeper and temporary file names |
| §19 property-based tests, MSI ≥ 80 | Pass | 9 seeded properties; MSI 83.20 % across all of `src` | 9 seeded properties pass; MSI 65–77 % in the measured groups, below 80 | 9 seeded properties (no shrinking); MSI not measured here |
| §26 / E-047 error messages | Pass | `testMessagesNeverEchoARejectedValue` |
| §31 coupling only through contract and PSR | Pass | `testNoDuckTyping`; `composer.json` requires only `kariricode/contract` and PSR packages |
| ASVS 5.0 V16 (Level 2) | Mapped | 16.2.2, 16.2.4, 16.2.5, 16.4.1, 16.5.2 and 16.5.3 met; the rest supported or out of scope for a library |
| §23.4 authenticated serialized payloads | Pass (opt-in) | `PayloadSigner`, `PayloadSigningTest`, property `testSignedEnvelopesVerifyAndAnySingleByteChangeIsRejected` |
| §32 lock, SBOM, pinned CI, signed tags | Partial | SBOM tool and SHA-pinned CI present; lock blocked; tags outside the repository |
| E-001 … E-009 | Pass | conformance suite (unchanged from QD-V40) |
| E-040 hooks only on non-readonly classes | Pass | `testNoPropertyHooksOnReadonlyClasses` |
| E-044 G4 keys | Pass | `extra.kariricode.spec = 4.3.3` |
| E-045 / E-046 PER-CS 3.1 | Partial | fixer 3.95 has no 3.1 set; `@PER-CS3.0` used and the E-046 rules hold |
| Error-code registry 8200–8249 | Pass | `testErrorCodesStayInTheComponentRange`, `testCodesAreUniqueAndInsideTheRegistryBlock` |
| One contract family per exception | Pass | `testEachExceptionImplementsExactlyOneContractFamily` |

## 3. Documentation coverage (§17)

Class-level docblocks of the 128 files in `src`, measured by searching each element's marker:

| Element | Files |
|---|---|
| C1 role | 128 / 128 |
| C2 preconditions | 8 / 128 |
| C3 side effects | 22 / 128 |
| C4 example | 44 / 128 |
| C5 references | 56 / 128 |

Classes written or rewritten since the V4.3.3 audit carry all five; the older ones do not.

## 4. Complexity baseline

Empty. The 14 breaches measured on 2026-10-01 were fixed with parameter objects and method extraction (ADR-016); `tools/complexity-baseline.json` is `[]`.

## 5. Psalm exemptions

1. `MixedAssignment` — `mixed` is the honest type at `BindableContainer::get()`, PSR-7 request attributes, results of instrumented callables and configuration readers (21 sites when the exemption is removed); every use must still narrow the value.
2. `PropertyNotSetInConstructor` for eight virtual (get-only) properties that Psalm 6 reports as uninitialized.

## 6. ARFA 1.3 principles (Level 1)

| Principle | Status | Where |
|---|---|---|
| P1 Immutable State | Partial by design | value objects, events, settings and `ActiveSpans` are `final readonly`; spans, accumulators and breakers are mutable by nature |
| P2 Reactive Flow | Not claimed | Level 1 component |
| P3 Adaptive Context | Pass | contract `ContextStorage`, per fiber by default, runtime storage when bound |
| P4 Protocol Agnosticism | Pass | wire formats in exporters; HTTP only behind PSR-15 middleware |
| P5 Continuous Observability | Partial | logs, metrics and traces; profiles deferred until OpenTelemetry Profiles leaves alpha, with trace correlation available now (ADR-019) |

## 7. Open items

1. **External.** kariricode/contract 2.11 is not on Packagist (latest 2.8.6). The lock file, `composer audit --locked` and CI wait for it; the suite runs against a stub built from the contract SPEC signatures.
2. **§19.** Keep MSI above 80 as code grows. The most surviving mutants remain in `ObservabilityServiceProvider` (61), `DecoratorFactory` (22), `InstrumentedCallable` (17) and `PrometheusExporter` (17); CI runs Infection over all of `src` in one pass.
3. **G2.** Docblock elements C2–C5 on the older classes (§3).
4. **G6.** Map the other ASVS chapters (V11 cryptography, V13 configuration).
5. **P5.** Revisit profiles when OpenTelemetry Profiles reaches beta (ADR-019).
