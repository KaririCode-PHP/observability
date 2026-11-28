# ADR-017: Telemetry integrity — signed queue payloads and mandatory redaction

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

**Queue payloads.** `QueueWorker` runs `unserialize()` on what it pops from a queue that other systems can write to. `allowed_classes` limits which classes are built, but an altered or foreign payload still reaches `unserialize()`, where a crafted string can exhaust memory or drive the allowed classes into unexpected states. Spec V4.3.3 §23.4 asks for serialized payloads that cross a process boundary to be authenticated.

**Log redaction.** Logs leave the host. `RedactionProcessor` masks e-mails, CPF and CNPJ numbers, card numbers, tokens and API keys, but `logging.redaction = false` switched it off in any environment.

## Decision

1. **`Integration\PayloadSigner`** signs a payload with HMAC-SHA-256:
   - envelope: `kc1.` + 64 hex characters + `.` + payload;
   - `verify()` compares MACs with `hash_equals()` and returns the payload, or null;
   - the key needs at least 32 bytes (8208), and the constructor marks it `#[\SensitiveParameter]` so stack traces never show it.
2. **Queue export.** `QueueExporter` signs when given a signer. `QueueWorkerOptions::$signer` makes the worker verify before `unserialize()`, and anything unsigned, altered or signed with another key is dropped.
3. **Redaction in production.** The provider refuses `logging.redaction = false` when `environment` is `production`, with `ConfigurationException` 8215. Other environments may still disable it, for local debugging.

## Consequences

- With a signer, a queue shared with other producers can no longer feed objects into this worker.
- **Signing is optional, to keep unsigned deployments working.** QD-V433 lists configuring a signer as required for ASVS L2.
- **One key, no rotation window.** Rotating means draining the queue first; accepting two keys during rotation is an open item.
- A production deployment with redaction disabled now fails at boot instead of leaking data silently.

## References

- RFC 2104 (HMAC).
- PHP manual, `hash_equals()` and `#[\SensitiveParameter]`.
- OWASP Deserialization Cheat Sheet.
- Spec V4.3.3 §23.4.
- ADR-006, ADR-013.
