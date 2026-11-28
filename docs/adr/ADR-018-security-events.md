# ADR-018: Security events in the OWASP Logging Vocabulary

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ASVS 5.0 Level 2 asks applications to log three kinds of event:

- **16.3.1:** every authentication operation, successful or not;
- **16.3.2:** every failed authorization;
- **16.3.3:** the documented security events and attempts to bypass controls.

It also asks that logs can be correlated by the processor in use (16.2.4), and that entries cannot be used for log injection (16.4.1).

The events happen in other components — authenticator, router, rate limiter. If each of them invents its own format, the events cannot be correlated, and a rate-limited or sampled logger may drop them.

The OWASP Application Logging Vocabulary Cheat Sheet proposes standard event names, with prefixes such as `authn_`, `authz_`, `excess_`, `input_validation_` and `malicious_`. It gives each name a level and an argument list (`authz_fail:userid,resource`).

## Decision

1. **`Security\SecurityEvent`** is a value object holding the vocabulary type, the level, a fixed description and the arguments:
   - named constructors cover the events the ecosystem produces: `authn_login_success`, `authn_login_fail`, `authn_login_lock`, `authz_fail`, `excess_rate_limit_exceeded`;
   - the constructor accepts any other vocabulary name;
   - in the arguments, control characters, `,` and `:` become `_`, and the length is cut at 128 characters;
   - an invalid type is a programming error: 8216.
2. **`Security\SecurityEventRecorder`** writes one line and increments `security_events_total{event}`. The line carries the vocabulary string under `event` and the flag `security: true`.
3. **Provider wiring.** `securityEventRecorderFactory()` (also bound in the container) logs to a `security` channel built like the application logger — enrichment, redaction, same handler — but:
   - with a minimum level of Info, whatever `logging.level` says;
   - never wrapped by `RateLimitedLogger`.
4. **This package's own refusals** are reported when a recorder is configured:
   - `RequestIdMiddleware` reports a replaced `X-Request-ID` as `input_validation_fail:x-request-id`;
   - `QueueWorker` reports an envelope that fails its signature check as `crypt_decrypt_fail:queue`.

## Consequences

- Components report security events with one call, in a format SIEM rules can key on, and the events are never dropped for volume.
- **Who the actor is** stays the caller's decision. User IDs and IP addresses may be personal data (the vocabulary's privacy note), and redaction still applies to them.
- **Format deviation.** The vocabulary writes list arguments in parentheses (`input_validation_fail:(zip,date_of_birth),joebob1`); here each item is its own argument (`input_validation_fail:zip,date_of_birth,joebob1`), which keeps parsing simple.
- **Vocabulary stretch.** `crypt_decrypt_fail` is the closest vocabulary event for a failed integrity check; the vocabulary has no dedicated integrity event.

## References

- OWASP Application Logging Vocabulary Cheat Sheet.
- ASVS 5.0 V16 (16.2.4, 16.3.1–16.3.3, 16.4.1); see `docs/security/ASVS-5.0-V16-MAP.md`.
