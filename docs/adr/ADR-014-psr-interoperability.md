# ADR-014: PSR interoperability — PSR-3, PSR-7/15, PSR-20 and Random\Randomizer

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

The ecosystem rule (contract ADR-001) is that logging is PSR-3, HTTP is PSR-7/15/17 and the clock is PSR-20. Spec V4.3.3 §19.2 asks for injectable time and randomness. The package had none of these:

- the middleware took arrays and callables;
- the logger was only PSR-3-shaped;
- `Clock` did not extend PSR-20;
- IDs, jitter and sampling called `random_bytes()` and `mt_rand()` directly.

## Decision

- **PSR-3.** `Logging\PsrLogger` adapts the structured `Logger` to `Psr\Log\LoggerInterface`:
  - the eight RFC 5424 levels, case-insensitive;
  - `Psr\Log\InvalidArgumentException` for anything else;
  - message and placeholders passed through unchanged, context kept structured.

  The provider binds it under `LoggerInterface` unless the application already did.
- **PSR-15.** `TracingMiddleware`, `MetricsMiddleware` and `RequestIdMiddleware` implement `MiddlewareInterface`:
  - the route comes from a request attribute (`_route`, set by kariricode/http after matching), never from the raw path;
  - unmatched requests are labelled `unmatched`;
  - exception messages stay out of span status and metrics;
  - a client `X-Request-ID` is kept only when it matches `[A-Za-z0-9._-]{1,128}`.
- **PSR-20.** `Contract\Clock` extends `Psr\Clock\ClockInterface` and adds `nanotime()`, so one clock serves this package, the circuit breaker and the rate limiter. The logger, the sampling processor, the health checker and the HTTP metrics read time through it.
- **Randomness.** `Tracing\IdGenerator` draws trace and span IDs from an injected `Random\Randomizer`:
  - the default engine is secure;
  - an all-zero draw is repeated;
  - tests seed `Mt19937`.

  The backoff jitter and the span sampler use the same API.

## Consequences

- Every PSR package is a `require`; `kariricode/http` provides the PSR-7 messages the tests use.
- **Still open (P2):**
  - `InstrumentedCallable` and the two processor-pipeline decorators read `hrtime()` directly;
  - `SystemClock` and the default sleeper are the intended adapters.
- `random_bytes()` remains only for temporary file names and the cache probe key, where values never reach behaviour.

## References

- PSR-3, PSR-7, PSR-15, PSR-20 (php-fig.org).
- RFC 5424 §6.2.1.
- W3C Trace Context §3.2.2.3 (all-zero IDs are invalid).
- Spec V4.3.3 §19.2.

## Amendment — 7.1.0 (2026-12-28)

`MetricsMiddleware` counts a method that is not one of RFC 9110, PATCH or QUERY
under the label `_OTHER`. 7.0.0 used the name in the request, whatever it was.

This narrows which labels the metrics can have. KaririCode Specification 4.11.0
§32.3 does not allow that within a major version, and makes no exception for
security. It is therefore an exception of this package, and the README names it
under *Compatibility*. It does not wait for 8.0, because until then the number
of series had no limit. An application that needs other methods apart, such as
those of WebDAV, counts them in a middleware of its own.
