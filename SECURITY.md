# Security Policy

Report vulnerabilities privately, through GitHub's
[security advisories](https://github.com/KaririCode-PHP/observability/security/advisories/new)
or to walmir.silva@kariricode.org, not in a public issue. Include the
affected version, a description and, if possible, a reproduction.

Supported version: the latest 4.x release.

Security-relevant behaviour of this package (ASVS 5.0 V16 map:
[docs/security/ASVS-5.0-V16-MAP.md](docs/security/ASVS-5.0-V16-MAP.md)):

- log redaction of personal data and credentials is on by default and
  cannot be turned off in production (ADR-017);
- queue payloads can be signed with HMAC-SHA-256, with key rotation, and
  are unserialized with an allow-list of classes (ADR-017);
- a malformed or hostile `X-Request-ID` is replaced, not copied into logs;
- exception messages never repeat a rejected value, and export failures
  never name the endpoint, which may hold credentials (Spec V4.3.3 E-047);
- security events follow the OWASP Logging Vocabulary and are never rate
  limited (ADR-018).
