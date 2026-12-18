# ADR-024: Class Names Without the Psr Prefix, and What 5.1.0 Deprecated Goes

**Status:** Accepted; amends ADR-014 (the PSR-3 adapter keeps its role under a new name) and ADR-022 (the per-failure classes wait for a later major release)
**Date:** 2026-12-17
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

A name states what a class does in the domain (Specification §16, §18).
`PsrLogger` named the standard it implements: the PHP-FIG interfaces keep
their names in `Psr\*`, and the KaririCode classes that implement them
carry the role, as every other KaririCode class does (§16, the `Interface`
suffix that KaririCode does not take from PHP-FIG). The two bridges of
ADR-023 were first written as `PsrLogHandler` and `Psr18Transport`, and the
provider option as `logging.psr_logger`; they were renamed before any
release.

No application uses the package yet, so the rename is a major release
and not a deprecation cycle. A major release also keeps the promise of
5.1.0: `decoratorUnsupported()` was deprecated until 6.0.0.

## Decision

1. `Core\Logging\PsrLogger` becomes `Core\Logging\LoggerAdapter`, and the
   provider's `psrLoggerFactory()` becomes `loggerAdapterFactory()`; the
   container still binds `Psr\Log\LoggerInterface` to it.
2. The bridges of ADR-023 are `ApplicationLogHandler` and
   `HttpClientTransport`, and the option is `logging.application_logger`
   with `ConfigurationException::applicationLoggerMissing()`.
3. `ConfigurationException::decoratorUnsupported()` is removed.
4. One class per failure (§8.4, ADR-022) waits for a later major release:
   the five exceptions that carry several codes keep them, and
   `ExceptionShapeTest` lists them.

## Consequences

- A 5.x caller of `PsrLogger`, `psrLoggerFactory()` or
  `decoratorUnsupported()` changes those names; nothing else breaks.
- An application that resolves `Psr\Log\LoggerInterface` from the
  container is unaffected.

## Alternatives Considered

1. **Keep `PsrLogger` as a deprecated alias until 7.0.0** — rejected: no
   application uses the package, and an alias keeps the name that the
   rename removes.
2. **Split the exceptions per failure in this release** — rejected for
   now: it touches every throw site of five exception classes and their
   documentation, and it does not depend on the rename.

## ARFA 1.3

Not affected: the rename changes no behaviour, and the removed constructor
had a replacement for each of its rules since 5.1.0.

## References

- KaririCode Specification §16, §18, §32.3
- ADR-014, ADR-022, ADR-023
