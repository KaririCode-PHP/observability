# ADR-022: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, Imposed Names, a Lane That Reads

**Status:** Accepted; amends ADR-021 (families, codes and private constructors stay)
**Date:** 2026-12-17
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; the
exception built at the line that finds the fault, never by a helper that
builds it for a caller. A name says what its declaration does, unless a
vendor interface or a specification imposes it (§18, E-089). An inline
override of an analyser names the tool limitation beside it (E-077), a test
carries `#[Test]` and no `test` prefix (§19.8, E-091), and an instruction
lane reads what it produces and keeps the cycle collector off (§13.4,
E-078, E-094).

5.0.0 had one named constructor that took a text:
`ConfigurationException::decoratorUnsupported($interface, $implementation,
$reason)`, called for twelve rules. Ten of those calls went through a
closure of `DecoratorSourceGenerator` that built the exception for its
callers, so the exception reported the closure's line. The constructors were
already private and no message repeated a rejected value, but no exception
carried typed data, and three messages placed a name unquoted. `Sampler`
and its four implementations name a method `shouldSample` that returns a
`SamplingResult`, not a boolean: the OpenTelemetry trace SDK names it
`ShouldSample`. Six inline overrides gave a reason of the domain, none of a
tool. 437 tests had a `test` prefix. The lane `observability` measured the
README's operations with OPcache only, read nothing they produced and left
the cycle collector on.

## Decision

1. **One rule per named constructor.** `ConfigurationException` gains
   `targetNotAnInterface()`, `implementationNotOfInterface()`,
   `implementationAnonymous()`, `interfaceHasProperties()`,
   `methodReturnsByReference()`, `instrumentedParameterByReference()`,
   `reflectionTypeUnknown()`, `staticReturnType()`,
   `parentWithoutParentClass()`, `objectDefaultValue()`,
   `decoratorNotOfInterface()` and `generatedClassMissing()`, all with code
   8205. `DecoratorSourceGenerator` carries the interface and the class it
   wraps in an `@internal` `DecorationTarget` through its rendering instead
   of a closure, and every check throws its rule's constructor where it
   finds the fault (E-074). `decoratorUnsupported()` is deprecated until
   6.0.0 and keeps its 5.0.0 behaviour.
2. **Typed failure data**, `public private(set)`, set after `new self`:
   `ConfigurationException::$setting`, `$interface`, `$implementation`,
   `$method`, `$parameter`, `$className`; `ContextSlotException::$type`;
   `ExportException::$exporter`; `InvalidMetricException::$metric`;
   `LogHandlerException::$handler`; `ServiceResolutionException::$serviceId`,
   `$expectedType`. The names in the messages of those exceptions are
   quoted, as the others are.
3. **Imposed names (E-089).** `shouldSample` stays on `Sampler`,
   `AlwaysOffSampler`, `AlwaysOnSampler`, `ParentBasedSampler` and
   `TraceIdRatioSampler`: the OpenTelemetry trace SDK names the method and
   has it return a `SamplingResult` (ADR-002). `ExceptionShapeTest` lists the
   five with that reason.
4. **Inline overrides.** Removing each of the six was tried: each still
   hides a Psalm or PHPStan error, and each now names the tool's limitation
   beside its domain note: a new `WeakMap` typed `WeakMap<object, mixed>`;
   the stubs of `http_get_last_response_headers()`; numeric-string keys
   that PHP turns into integers; a method called by name; the constructor
   of a class known only at runtime; an include path known only at runtime.
5. **Tests.** The 437 tests with a `test` prefix take the name of the
   behaviour they check, and SECURITY.md and the ASVS map follow (§19.8,
   E-091). The test of messages accepts the names of methods, parameters
   and generated classes as identifiers, and checks that every code has an
   exercised factory rather than one factory per code.
6. **The lane reads.** `observability` keeps its workload, a span started
   and ended, a counter incremented and an entry logged 1,000 times per
   pass, now reads every span and the counter, keeps the cycle collector
   off, fails when a count differs and runs with OPcache and with JIT.
   Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 41,302,222 | 41,306,196 |
   | jit | 30,427,162 | 30,426,446 |

   The 5.0.0 baseline of the old lane, 40,611,982, came from a workload
   that read nothing and a collector that could run; the new counts replace
   it. The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.
7. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the five classes that carry several codes) and the removal of
   `decoratorUnsupported()`.

## Consequences

- A handler reads the interface, the class, the method, the parameter or
  the setting from typed properties; messages are not part of the
  compatibility promise (§32.3).
- A 5.0 caller of `decoratorUnsupported()` keeps working until 6.0.0.
- `composer perf-cachegrind` gates what the lane reads, with OPcache and
  with JIT.

## Alternatives Considered

1. **Keep the closure, built once per decoration** — rejected: the
   exception would report the closure's line (E-074).
2. **Rename `shouldSample` to `sample`** — rejected: the OpenTelemetry SDK
   names it, and users of other OpenTelemetry SDKs find it under that name.
3. **Keep the old lane as it was** — rejected: a workload that reads
   nothing can be optimised away, and the collector moves the count (E-094).

## References

- KaririCode Specification 4.8.1 §8.4, §13.4, §18, §19.8, §32.3; errata
  E-073, E-074, E-077, E-078, E-089, E-091, E-094
- ADR-002, ADR-008, ADR-020, ADR-021
