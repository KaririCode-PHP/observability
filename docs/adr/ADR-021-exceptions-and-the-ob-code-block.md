# ADR-021: Exceptions on the kariricode/exception Bases, Codes in ObCode

**Status:** Accepted; amends ADR-012 (families, codes and messages stay)
**Date:** 2026-11-27
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ADR-012 built the exceptions on an abstract `ObservabilityException`
(extends `\RuntimeException`, implements `ExceptionInterface`), with eight
final classes, one kariricode/contract family each. Each factory passed an
integer literal from the registry block 8200–8249 to the constructor, and
messages carried no prefix.

kariricode/exception 2.0 now provides that machinery for every component:
abstract bases for the six families, each extending the matching SPL
exception and implementing its contract family; the `ErrorCode` interface
for a code enum, with `prefix()` and `block()`; the `[PREFIX_code]` prefix,
applied with control characters escaped; and CODE-BLOCKS.md, the registry
of record for code blocks (Spec V4.3.3 §8.4). It lists 8200–8249 for
kariricode/observability under the prefix OB, status claimed.

## Decision

- `ObCode`, an int-backed enum implementing `ErrorCode`, holds the eighteen
  codes with the same numbers: prefix OB, block 8200–8249.

  | Range | Area | Exception (family) |
  |---|---|---|
  | 8200–8202 | trace context | `InvalidTraceContextException` (Validation) |
  | 8203–8208 | configuration | `ConfigurationException` (Configuration) |
  | 8209 | context slots | `ContextSlotException` (Runtime) |
  | 8210–8214 | export | `ExportException` (Runtime) |
  | 8215 | configuration | `ConfigurationException` (Configuration) |
  | 8216–8219 | security events | `InvalidSecurityEventException` (Validation) |
  | 8220–8229 | metrics | `InvalidMetricException` (Validation) |
  | 8230–8239 | log handlers | `LogHandlerException` (Runtime) |
  | 8240–8249 | container | `ServiceResolutionException` (ContainerFailure) |

  8202, 8211–8213, 8222 and 8240 stay retired and are never reused.
- The eight classes extend the kariricode/exception base of their family
  and keep a private constructor behind their named factories. Each
  factory passes an `ObCode` case.
- `$errorCode` is the `ObCode` case; `getCode()` returns its integer.
- `ObservabilityException` is removed; `DecoratorSourceGenerator` types
  its failure closure as `ConfigurationException`, the only exception it
  builds. Message wording does not change; messages now start with
  `[OB_8203]` and the like, and the base escapes control characters in the
  whole message.
- `ObCode` is the one backed enum besides the pure ones E-003 asks for,
  because `ErrorCode` extends `BackedEnum`. The conformance suite checks
  that every exception extends a kariricode/exception base, passes an
  `ObCode` case and declares no constant, and that every case sits in the
  block and is not a retired value; `CodeBlockRegistryTest` checks the
  table, the registry row and the layout above. The registry row moves
  from claimed to released, in kariricode/exception, when 4.0.0 is tagged.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep `ObservabilityException` between the bases and the eight classes | a class has one parent, and it has to be the family base |
| Keep it as a marker interface, as kariricode/dependency-injection does | nothing in the package catches it; `$e->errorCode instanceof ObCode` answers "did observability throw this" without a second type |
| Keep integer literals next to the enum | two places would define a code |

## Consequences

### Positive

- One exception model across the components; edges and logs read the same
  `errorCode`, prefix and family everywhere.
- The codes and their layout are one enum, checked against the registry.

### Negative

- `kariricode/exception` ^2.0.2 is a runtime dependency.
- `catch (ObservabilityException $e)` no longer exists; catch a family, or
  check `$e->errorCode instanceof ObCode`.
- The SPL parent follows the family: the Configuration exceptions now
  extend `\InvalidArgumentException`, the Validation ones `\DomainException`
  and `ServiceResolutionException` `\LogicException`, where all extended
  `\RuntimeException`.
- A log reader that matched whole messages sees the `[OB_code]` prefix.

4.0.0 is the first release of the package on Packagist, so no installed
version depends on the removed root.

## ARFA 1.3

Not affected: the failure model of the pillars does not change; the facade
still catches every failure before it reaches application code.

## References

- KaririCode Spec V4.3.3 §8.1, §8.4, §10; errata E-003, E-047.
- kariricode/exception 2.0.2: `ErrorCode`, `ErrorCodeTable`, the family
  bases and CODE-BLOCKS.md (https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md).
- ADR-012; kariricode/authorization ADR-010 and kariricode/circuit-breaker
  ADR-006 (the same move).
