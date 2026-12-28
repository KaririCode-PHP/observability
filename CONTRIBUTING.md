# Contributing to kariricode/observability

## Setup

```bash
composer install     # the runtime, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of the runtime and toolchain locks, secret scan
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`)
installs the tools and runs this repository's configs (ADR-020). Install
once the release that `.github/workflows/ci.yml` pins by version and SHA-256.
Mutation testing needs pcov or Xdebug.

## Gates (KaririCode Spec V4.11.0 §29.1)

| Script | Passes when |
|---|---|
| `composer phpstan` | level max on `src`, `tests` and `benchmarks`, 0 errors, cognitive complexity ≤ 15 per method |
| `composer psalm` | level 1 on `src`, 0 errors |
| `composer cs-check` | no file to fix (PER Coding Style) |
| `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 (`tools/complexity-baseline.json` may only shrink, and is empty) |
| `composer test` / `composer test-conformance` | green |
| `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| `composer security` | valid manifest, no advisories, no secrets, and the tests that inject a fault or a hostile input into a security path (`kcode test --group=fail-closed`) end in a refusal |

Update `docs/quality/QD-V4110-COMPLIANCE.md` when a gate result changes.

## Rules (ARFA 1.3 Level 1 · Spec V4.11.0)

- `declare(strict_types=1)`; one symbol per file; concrete classes `final`;
  value objects, events and settings `final readonly`; enums pure, except
  the code table `ObCode`.
- No `*Interface`, `*Manager`, `*Helper`, `*Util` names; no
  `toArray()`/`fromArray()`/`jsonSerialize()`; no mutable static state; no
  duck typing; property hooks only on classes that are not readonly.
- Time through `Clock`, randomness through `Random\Randomizer`; request
  state only in the contract's `ContextStorage`.
- Telemetry never fails the application: the facade, the logger and the
  exporters catch their own failures.
- Exceptions: named factories only, behind a private constructor; each
  extends the kariricode/exception base of one family and passes an
  `ObCode` case (ADR-021); a new code takes the next free number of its
  range, and a retired number is never reused; messages never repeat a
  rejected value (E-047).
