# QD-V4110-COMPLIANCE: kariricode/observability

Quality record of version 7.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`e3c15c9bf`](https://github.com/KaririCode-PHP/observability/commit/e3c15c9bf035fe2b211c547984b01f7253b9f83d),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 251 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 617 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 151 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | observability: 40,606,237 opcache (-3.64%), 29,740,491 jit (-3.38%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 719 tests, 10,817 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 93.30% (1,962 of 2,103), domain 94.94% (1,031 of 1,086); branches: 91.73% (1,741 of 1,898), domain 91.89% (1,009 of 1,098) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 87%, 2,679 mutants, 339 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 43 tests, 1,926 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 130 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 146 run, 24 illustrative | pass |

## Reproduction

[CI run 52397782354](https://github.com/KaririCode-PHP/observability/actions/runs/52397782354) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`e3c15c9bf035fe2b211c547984b01f7253b9f83d`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews read the documentation and the changelog against the code, and their corrections are in place. This review read every change since then, the README and the whole 7.1.0 section of the changelog: the version, the supported version and the required kariricode/exception ^3.0 agree. It had these texts corrected: SPEC-001 named Exception 2.0 and left the package out of the runtime dependencies, the docblock of ConfiguratorBridge said that a setting of the wrong type takes its default, although it throws since 7.0.0, and the changelog did not name the versions of the companion packages that this release needs. |
| G3: a manual review for P0 issues | Accepted, no P0 | Earlier reviews tested the redaction of collections, 310,182 label sets and samples with labels of other types, and found no critical defect. Since then only the version constant and one comment have changed under src/. This review found no use of the exception classes that Exception 3.0 replaced, ran the 63 exception tests and the 42 tests of the service provider with Exception 3.0.1, sent 20,000 requests with different unknown HTTP methods through MetricsMiddleware, which left one group of series and used no more memory, and ran the pairing of the README with kariricode/logging 5.3.0 and kariricode/configurator 7.1.0. It also read and ran the 11 tests added last, for a database, a cache, a metric store and a tracer that fail and for the Prometheus file: they pass, and 16 deliberate faults in the code they cover made them fail. |
| G4: the declared levels have evidence | Accepted | An earlier review checked the ASVS 5.0 level 2 rows of SECURITY.md and of the V16 map against the code; neither the rows nor the behaviour of that code has changed since. This review ran the 43 conformance tests, which cover the ARFA 1.3 level 1 rules, the declarations in composer.json and the version constant: all passed. |

This review did not run the complete test suite, mutation testing or the performance measurements, and it sent no data to a real collector or Prometheus server. An application that also uses kariricode/logging or kariricode/configurator has to update them to 5.3 and 7.1 or later together with this release. An object that the application changes before BufferedLogger exports it is exported as changed, without a second redaction; the README lists this limit. A collection with list keys is written as a JSON list when something in it was masked and as an object otherwise. Labels must be strings, as documented: a value of another type is recorded, but the Prometheus exporter then fails with a TypeError, as in 7.0.0.
