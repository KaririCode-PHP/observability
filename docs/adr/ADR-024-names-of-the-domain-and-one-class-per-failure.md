# ADR-024: Names of the Domain, One Class per Failure, and What 5.1.0 Deprecated Goes

**Status:** Accepted; amends ADR-014 (the PSR-3 adapter keeps its role under a new name), ADR-021 (the families and codes stay, the classes change) and ADR-022 (its plan for 6.0.0 is carried out)
**Date:** 2026-12-17
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

A class is a noun phrase of the domain (Specification §16.0). Three names
of 5.1.0 described the code instead:

- `PsrLogger` named the standard it implements. The PHP-FIG interfaces
  keep their names in `Psr\*`; a KaririCode class carries its role, as the
  interfaces drop the `Interface` suffix (§16.3).
- `TracerImpl` and `SpanImpl` said only that they implement an interface,
  which is what any class that implements one does. They came with the
  4.0 import, and the naming check of Devkit 1.9.0 does not look for the
  suffix.

The two bridges of ADR-023 were first written as `PsrLogHandler` and
`Psr18Transport`, and the provider option as `logging.psr_logger`; they
were renamed before any release.

§8.4 asks for one final class per failure, whose private constructor fixes
its code (E-073, E-074; kariricode/exception ADR-006). 5.1.0 brought every
named constructor to one rule and typed data, and kept five classes that
carry several codes until the next major release (ADR-022):
`ConfigurationException` (seven codes), `ExportException`,
`InvalidMetricException`, `InvalidTraceContextException` and
`ServiceResolutionException` (two each).

No application uses the package yet, so the renames are part of this
major release, not a deprecation cycle. The release also keeps the
promise of 5.1.0: `decoratorUnsupported()` was deprecated until 6.0.0.

## Decision

1. **Names.** `Core\Logging\PsrLogger` is `Core\Logging\LoggerAdapter`,
   and the provider's `psrLoggerFactory()` is `loggerAdapterFactory()`;
   the container still binds `Psr\Log\LoggerInterface` to it.
   `Core\Tracing\TracerImpl` is `Core\Tracing\Tracer`, and
   `Core\Tracing\SpanImpl` is `Core\Tracing\Span`. Where a file names both
   a class and the contract it implements, it imports the contract as
   `TracerContract` or `SpanContract`, as kariricode/error-handling does
   with `ErrorHandler` and kariricode/authenticator with `Identity`.
2. **The bridges of ADR-023** are `ApplicationLogHandler` and
   `HttpClientTransport`, and the option is `logging.application_logger`.
3. **One class per code.** Each `ObCode` case has its own final class,
   named after the case with the `Exception` suffix of §16.3; its private
   constructor takes the message and fixes the code, so no named
   constructor picks one:

   | Code | Class | Named constructors |
   |---|---|---|
   | 8200 | `InvalidTraceIdException` | `malformed` |
   | 8201 | `InvalidSpanIdException` | `malformed` |
   | 8203 | `InvalidSamplingRatioException` | `outsideUnitInterval` |
   | 8204 | `DiscoveryUnavailableException` | `classFinderMissing` |
   | 8205 | `DecoratorUnsupportedException` | the twelve rules of 5.1.0, same names |
   | 8206 | `DecoratorCacheUnwritableException` | `notAWritableDirectory` |
   | 8207 | `ProviderNotRegisteredException` | `bootBeforeRegister` |
   | 8208 | `InvalidSettingException` | `outOfRange`, `applicationLoggerMissing` |
   | 8210 | `ExportFailedException` | `reportedBy` |
   | 8214 | `ExportStreamUnavailableException` | `cannotOpen` |
   | 8215 | `RedactionRequiredException` | `disabledInProduction` |
   | 8220 | `InvalidMetricNameException` | `malformed` |
   | 8221 | `NegativeIncrementException` | `onCounter` |
   | 8241 | `ServiceTargetMissingException` | `noObjectFor` |
   | 8242 | `UnexpectedServiceTypeException` | `entryOfAnotherType` |

   `ContextSlotException` (8209), `InvalidSecurityEventException` (8216)
   and `LogHandlerException` (8230) keep their names and now fix their
   code in the constructor too. Each class keeps the family base, the
   message and the typed data of the constructors it took over.
4. **`ConfigurationException::decoratorUnsupported()` is removed.**
5. **The conformance tests check the shape:** `ExceptionShapeTest` lists
   no class with several codes, and `ArfaConformanceTest` asks each
   exception for a private constructor that fixes one `ObCode` case.

## Consequences

- A 5.x caller changes the class names above, the factory names of
  decision 3, and a `catch` of one of the five removed classes; a `catch`
  of a family (`Configuration`, `Validation`, `Runtime`,
  `ContainerFailure`) or of `ExceptionInterface` keeps working, and the
  codes keep their values and meanings.
- An application that resolves `Psr\Log\LoggerInterface` or the
  `Contract\Tracer` interface from the container is unaffected.
- 143 public types instead of 133: fifteen classes replace five.

## Alternatives Considered

1. **Keep the old names as deprecated aliases until 7.0.0** — rejected:
   no application uses the package, and an alias keeps the name that the
   rename removes.
2. **`RecordingSpan` and a qualified tracer name** — rejected: the
   package has one tracer and one recording span; the contract takes the
   alias where both meet, as in the components named in decision 1.
3. **Split the exceptions in a later major release** — rejected: ADR-022
   planned the split for 6.0.0, and a second major release for it would
   break the same callers twice.

## ARFA 1.3

- **P4 Protocol Agnosticism:** one class and one code per failure keep the
  answer of every edge a function of the type, not of the text.

## References

- KaririCode Specification §8.4, §16.0, §16.3, §32.3
- kariricode/exception ADR-006
- ADR-014, ADR-021, ADR-022, ADR-023
