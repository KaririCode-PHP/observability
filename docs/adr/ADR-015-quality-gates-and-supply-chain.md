# ADR-015: Quality gates and supply chain for Spec V4.3.3

**Status:** Accepted; superseded by ADR-020 in how the tools are installed and run (the gates and budgets stay)
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Spec V4.3.3 §29 makes the following gates conditions of release:

- **G1:** phpstan, cs-check, complexity, test, infection, test-conformance, psalm, security;
- **G4:** `extra.kariricode.arfa` and `.asvs`, plus `spec` per E-044;
- **G6:** the security gate.

§32 asks for a committed `composer.lock`, an SBOM, signed tags and actions pinned by commit SHA.

The package had no complexity, mutation, security or SBOM tooling, declared `extra.arfa` in the old format, and ignored `composer.lock`.

## Decision

- **`composer complexity`** runs `tools/complexity.php`, which measures each method on the AST (nikic/php-parser):
  - cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4;
  - data carriers and attribute classes are exempt from the parameter budget;
  - more than 10 public methods is reported as a soft warning.

  Existing breaches are listed in `tools/complexity-baseline.json`. The gate fails on a new breach, on a value above its baseline, and on an entry that improved, so the baseline only shrinks (14 entries today).
- **`composer infection`** uses `infection.json.dist`: MSI and covered MSI ≥ 80, on `src`.
- **`composer security`** runs `composer audit --locked` and `tools/secret-scan.php`:
  - patterns: private keys, cloud and VCS tokens, long literal credentials;
  - `secret-scan: allow` marks a deliberate fixture.
- **`composer sbom`** writes a CycloneDX 1.5 document from `composer.lock`: purl, licences, dist SHA-1, VCS reference.
- **CI** (`.github/workflows/ci.yml`) runs the gates on PHP 8.4 and 8.5. The actions are pinned by commit SHA:
  - `actions/checkout` v7.0.1 = `3d3c42e5aac5ba805825da76410c181273ba90b1`;
  - `shivammathur/setup-php` 2.37.2 = `f3e473d116dcccaddc5834248c87452386958240`.

  Both were resolved with `git ls-remote` on 2026-10-01.
- **Lock file.** `composer.lock` is no longer ignored.
- **G4 metadata.** `extra.kariricode` declares ARFA 1.3 level 1, ASVS 5.0 level 2 and spec 4.3.3.
- **Coding standard.** PER-CS stays at the fixer's `@PER-CS3.0` set: PHP-CS-Fixer 3.95 ships no 3.1 set, and the E-046 rules (no hard line limit, `fn(` without a space) already hold.

## Consequences

- **Lock and CI blocked.** The lock cannot be generated until contract 2.11 is on Packagist, so the CI's `composer install` and `audit --locked` stay red until then. The SBOM tool was checked against a harness-only lock.
- **Not measured here.** The local harness has no coverage driver, so MSI is unknown until CI runs Infection with pcov.
- **Approximate metrics.** The complexity numbers approximate PHPMD and SonarSource. `??` counts as a decision, which raises the provider's factory methods above 10.
- **Pending.** Signed tags depend on the release process, not on this repository.

## References

- Spec V4.3.3 §13, §19, §29, §31, §32, E-044, E-045, E-046.
- T. J. McCabe, "A Complexity Measure", IEEE TSE, 1976.
- G. A. Campbell, "Cognitive Complexity", SonarSource, 2018.
- CycloneDX 1.5 specification.
- GitHub, "Security hardening for GitHub Actions" (pin actions to a full-length commit SHA).
