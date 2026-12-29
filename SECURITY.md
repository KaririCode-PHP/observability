# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

Report vulnerabilities privately, through GitHub's
[security advisories](https://github.com/KaririCode-PHP/observability/security/advisories/new)
or to [security@kariricode.org](mailto:security@kariricode.org), not in a public issue. Include the
affected version, a description and, if possible, a reproduction.

Supported version: the latest 7.x release.

Security-relevant behaviour of this package (ASVS 5.0 V16 map:
[docs/security/ASVS-5.0-V16-MAP.md](docs/security/ASVS-5.0-V16-MAP.md)):

- log redaction of personal data and credentials, by the name of a value and
  by its shape, is on by default and cannot be turned off in production
  (ADR-017, ADR-025);
- redaction fails closed: a text that a pattern cannot search and an object
  that cannot be read are replaced whole, and an entry whose processor throws
  is written without its message and context;
- redaction reads each object of an entry once and writes at most 10,000
  items of it, so a large object graph cannot take the memory of the process
  (CWE-770); the length of a text has no limit;
- bytes that are not UTF-8 keep no log entry and no span out of the log or a
  batch of `JsonExporter`: they become U+FFFD;
- `MetricsMiddleware` counts the methods it does not know as `_OTHER`, so a
  client cannot add metric series;
- `BufferedLogger` exports the entries after the processors of the logger it
  wraps, so they are redacted too;
- spans redact attributes, events, exception messages and the status
  description as they record them (ADR-025);
- queue payloads can be signed with HMAC-SHA-256, with key rotation, and
  are unserialized with an allow-list of classes (ADR-017);
- a malformed or hostile `X-Request-ID` is replaced, not copied into logs;
- a malformed `traceparent` or B3 header starts no context, and what is not an
  identifier in them never reaches a log or an outgoing call;
- exception messages never repeat a rejected value, and export failures
  never name the endpoint, which may hold credentials (Spec V4.3.3 E-047);
- security events follow the OWASP Logging Vocabulary and are never rate
  limited (ADR-018).

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). Chapter V16 is mapped
requirement by requirement in
[docs/security/ASVS-5.0-V16-MAP.md](docs/security/ASVS-5.0-V16-MAP.md);
this table maps the other chapters the package touches. ASVS verifies
applications, so each row names what the package does and what stays
with the application. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.5.2 safe deserialization | 2 | `QueueWorker` checks the HMAC before `unserialize()` runs, so an unsigned, altered or foreign payload never reaches it, and then restores only the classes in `allowed_classes` | configure a `PayloadSigner` on producers and workers | `PayloadSigningTest::theWorkerExportsSignedBatchesAndDropsEverythingElse`, `QueueExporterTest::payloadWithDisallowedClassesIsDropped`, `theWorkerRunsNoCodeOfAClassOutsideTheAllowList` |
| V2.2.1 input validation | 1 | an incoming `X-Request-ID` is kept only when it matches `[A-Za-z0-9._-]{1,128}`; otherwise a new one replaces it and, with a recorder, `input_validation_fail` is reported; trace headers must match the W3C or B3 format | — | `HostileHeadersTest`, `SettingsTest::requestIdsAcceptOnlySafeCharacters`, `MiddlewareTest::requestIdMiddlewareReplacesAnIdThatCouldInjectLogLines` |
| V11.1.1 key lifecycle | 2 | `PayloadSigner` takes a current key and previous keys, so keys rotate without dropping queued envelopes | write the key management policy and remove a previous key once the queue is drained | `PayloadSigningTest::rotationAcceptsThePreviousKeyUntilItIsDropped` |
| V11.2.1, V11.4.1 validated implementation, approved hash | 2 | the MAC is `hash_hmac('sha256')` from PHP's hash extension, compared with `hash_equals()` | — | `PayloadSigningTest::aSignedPayloadVerifiesAndAnAlteredOneDoesNot`, `PropertyTest::signedEnvelopesVerifyAndAnySingleByteChangeIsRejected` |
| V11.2.3 128-bit security | 2 | every accepted key, current or previous, must be at least 32 bytes (8208) | generate keys with a CSPRNG | `PayloadSigningTest::aShortKeyIsRejected`, `everyAcceptedKeyMustBeLongEnough` |
| V13.3.1 secrets management | 2 | keys are constructor arguments; nothing reads them from code or files | read them from the environment or a secret store | `PayloadSigner` (see its docblock) |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5 | keep the application's own inventory | CI, `composer sbom` |

## Supply chain

- Runtime dependencies: `kariricode/contract` (the interfaces of the context
  storage, the retry policy, the circuit breaker, the rate limiter, the
  container and the pipeline processors), `kariricode/exception` (the bases of
  the exceptions), `psr/clock`, `psr/http-message`, `psr/http-server-middleware`
  and `psr/log` (the interfaces of the clock, the middleware and the loggers),
  and the PHP extension mbstring (cutting text at its limit).
  `psr/http-server-middleware` brings `psr/http-server-handler`.
- `composer.lock` and `devkit.lock` are committed. `composer security` audits
  the runtime and the toolchain, scans the tree for secrets and runs the
  fail-closed tests. CI runs it on `main` and on every pull request.
- `composer sbom` writes a CycloneDX 1.5 document from both locks; CI keeps it
  as a build artifact, and since 7.1.0 the GitHub release has it as an asset.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action
  by its full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).
