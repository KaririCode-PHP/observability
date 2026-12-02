# ADR-020: Quality Gates through KaririCode Devkit, with the Root Configs

**Status:** Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1); supersedes ADR-015 in how the tools are installed and run, in the secret scan, the SBOM tool and the CI layout
**Date:** 2026-11-27
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ADR-015 set up the gates of Spec V4.3.3 §29 with the tools in
`require-dev`, a package-local `tools/complexity.php` that measured
cyclomatic and cognitive complexity, nesting and parameters on the AST,
`infection.json.dist`, a secret scan over five directories with a
`secret-scan: allow` marker, and a CI matrix that ran every gate on PHP 8.4
and 8.5. The lock file waited for kariricode/contract 2.11 on Packagist.

The contract is on Packagist (2.11.0 and 2.12.x), and kcode 1.2.x runs the
configs a component commits when `devkit.php` sets `'root_configs' =>
true`, installing the versions it pins into `.kcode/` with a lock of its
own. kariricode/router, exception, circuit-breaker, rate-limiter,
dependency-injection, authorization and the transport packages run their
gates this way, with one shared `tools/complexity.php`, `tools/sbom.php`
and secret scan.

## Decision

| Item | Before (ADR-015) | Now |
|---|---|---|
| Tools | `require-dev`: PHP-CS-Fixer, Infection ^0.35, nikic/php-parser, PHPStan, PHPUnit ^11, Psalm | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `require-dev` | the tools and nyholm/psr7 | nyholm/psr7 ^1.8.2 and psr/http-factory ^1.1 only: the middleware tests need a PSR-7 implementation resolved in the same tree as psr/http-message; the lower versions raise PHP 8.4 deprecations against the lowest dependencies |
| Cyclomatic, nesting, parameters | the package's `kcode complexity` | the ecosystem's `kcode complexity` over `src`; constructors of readonly classes whose parameters are all promoted stay exempt; the baseline stays empty |
| Cognitive complexity | the package's `kcode complexity`, on `src` | the PHPStan rule, on `src`, `tests`, `tools` and `benchmarks` |
| Mutation testing | `composer infection`, `infection.json.dist` | `composer mutation`, `infection.json5`, every thread: the tests write to uniquely named temporary paths |
| Secret scan | five directories; `secret-scan: allow` marks a fixture | the shared scan, over every text file but `vendor/`, `build/` and `.git/`, with a self-test that plants a key; it has no allow marker, and the two fixtures that carried one match none of its patterns |
| `composer security` | audit of the runtime lock, secret scan | `composer validate --strict`, audit of the runtime lock and of `.kcode/composer.lock`, the secret scan and its self-test, and the `fail-closed` group (§29.1): signed queue payloads, redaction in production, hostile request IDs |
| SBOM | `--output=`; runtime packages, `--dev` adds the rest | the shared `kcode sbom`: `composer sbom` writes `sbom.cdx.json`, the version from `COMPOSER_ROOT_VERSION`, the toolchain marked `excluded` |
| `composer check` | `composer quality`: every gate but mutation | style, PHPStan, Psalm, complexity, the three suites, mutation |
| `composer.lock` | ignored, then waiting for the contract | committed with the runtime, resolved from Packagist with a clean Composer home; `export-ignore` |
| CI | every gate on PHP 8.4 and 8.5 | the gates on PHP 8.4 with pcov, then the suites on PHP 8.5 with the lowest versions the constraints allow; dependency review on pull requests |
| `extra` | `branch-alias` `4.0-dev`; no error-code range | `branch-alias` `4.x-dev`; `error-code-range` `OB 8200–8249` (ADR-021) |

PHPUnit 11 and Infection 0.35.5 are the versions the suites and the gate
were measured with, as in kariricode/circuit-breaker (its ADR-005). kcode
suggests the Infection 0.29 line, which pairs with PHPUnit 12.

CI installs kcode 1.3.1 by version and SHA-256. Actions stay pinned by
commit SHA, with the release each pin resolves to in a comment.

Analysing `benchmarks/` found one call whose result was dropped: the
direct-call case ran a pure closure for nothing. Both call cases now
return their result.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the tools in `require-dev` | their dependencies would enter the component's lock and audit surface, and versions would drift between components |
| Keep the package's own complexity tool | the shared checker makes the budgets read the same in every component; the cognitive rule moves to PHPStan, which already walks every method |
| Keep the PHP 8.4 and 8.5 matrix for every gate | analysis and mutation give the same answer on both; PHP 8.5 runs the suites against the lowest dependencies, which the matrix never tried |

## Consequences

### Positive

- The same gates, with the same commands, as the other components.
- The cognitive rule now reaches the tests, the tools and the benchmarks.
- Both locks are audited, and the lowest dependencies are tested.

### Negative

- `composer install` alone does not bring the tools; contributors install
  kcode once (CONTRIBUTING.md).

## ARFA 1.3

Not affected: the decision concerns delivery.

## References

- KaririCode Spec V4.3.3 §13, §19, §24, §29, §31, §32.
- ADR-015 (the gates and their budgets).
- kariricode/circuit-breaker ADR-005 and kariricode/dependency-injection ADR-008 (the same move).
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
