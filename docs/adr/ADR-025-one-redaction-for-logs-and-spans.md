# ADR-025: One Redaction for Logs and Spans, by Name and by Shape

**Status:** Accepted; completes ADR-017 (redaction stays mandatory in production)
**Date:** 2026-12-21
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

`RedactionProcessor` searched strings for shapes: email addresses, CPF, CNPJ,
card numbers, Bearer tokens, `api_key` and `secret` assignments. A secret
has no shape. An adversarial run of the ecosystem lab
(`KaririCode-PHP/examples`, `labs/ecosystem-integration`) logged eight secrets
under `password`, `token`, `api_key`, `Authorization`, `Cookie` and
`private_key` with the provider in `production`: all eight were written. The
lab documented the way out as the `sanitize` processor of
kariricode/logging, which an application that uses only this package does not
have.

Spans had no redaction: an attribute `db.connection.password` and the
message of a recorded exception left in the OTLP payload. Specification §20.3
and §23.7 ask for redaction in telemetry, not only in logs.

## Decision

- `Core\Redaction\Redactor` (`@internal`) holds the rule once.
  `RedactionProcessor` applies it to log entries and `Span` to what it
  records.
- **By name.** A value is masked whole when its name ends with a sensitive
  one, compared without case and separators; `auth`, `pin` and `rg` match
  whole. A plain object is replaced by its masked public properties only when
  one of them is sensitive. Exceptions, dates, enums and `JsonSerializable`
  objects pass, since they define their own form.
- **By shape.** The patterns gain credentials in URLs, `Authorization` and
  `Cookie` headers, PEM private keys, and password assignments in DSN, JSON,
  query-string and `key=value` form.
- **Spans redact as they record**, not in the exporter: every exporter,
  `QueueExporter` included, receives a clean span. No setting turns it off;
  `logging.redaction` governs logs only.
- Nesting past 32 levels is replaced by `[DEPTH_LIMIT]`.
- kariricode/logging keeps its own list of names. Sharing it would couple two
  packages that work alone (Specification §31), and the contract package holds
  interfaces, not rules.

## Consequences

- An application that uses this package alone no longer needs another one to
  keep a password out of its logs. With both, each masks at its own boundary.
- `session.id`, an email address or a card number in a span reads as a marker.
- Each string attribute costs the search of its text. Spans without attributes
  cost the same as before (the instruction lane of ADR-022 does not move).
- Metric labels are not redacted. A label holds a value from a small, known
  set; a secret there would first be unbounded cardinality. The README lists it
  as a limit.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Require the `sanitize` processor of kariricode/logging | an obligatory dependency between two independent packages |
| Redact in `OtlpJsonExporter` | each exporter would need it, and a queued span would hold the secret |
| Mask only by shape, with more patterns | a password has no shape |

## References

- KaririCode Specification 4.9 §20.3, §23.7, §31; ADR-017, ADR-022, ADR-023.
- OWASP Logging Cheat Sheet; CWE-532; ASVS 5.0 V16.2.5.

## Amendment — 7.1.0 (2026-12-28)

The redaction of log entries covers what 7.0.0 left open:

- It masks the elements of an `ArrayObject`, an `ArrayIterator` or an
  `SplFixedArray`. A collection with something to mask is written as an array of
  its elements.
- It replaces a text that a pattern cannot search by `[REDACTION_FAILED]`. For a
  pattern with the `u` modifier, that is any text that is not UTF-8.
- It reads each object once and writes at most 10,000 items of a context,
  counting every level. `[ITEM_LIMIT]` marks the cut.
- `BufferedLogger` exports an entry as the wrapped logger wrote it, after its
  processors, and no longer one that this logger drops or that is below its
  level. A `Logger` of the application does not say what it wrote: its entries
  are all exported, after the built-in rule.

An entry can therefore hold less than in 7.0.0, and an exporter can receive
fewer entries. KaririCode Specification 4.11.0 §32.3 does not allow a minor
version to narrow what it accepts, and makes no exception for security. These
are therefore exceptions of this package, and the README names them under
*Compatibility*. They do not wait for 8.0, because until then one log entry
could take the memory of a process, and an entry could hold what this rule
should mask. The limit of items is fixed. An application that exports more than
it logs lowers the level of the wrapped logger and lets its handler choose what
to write.

## Amendment — 7.2.0 (2027-01-01): data in the buffer, one shape, and exceptions

- The buffer of `BufferedLogger` holds data. `RedactionPass` has a second end for it:
  what JSON writes for a context, with no object of the caller in it. An object that
  had nothing to mask used to stay in the buffer as the object itself, so what the
  application changed in it before the export was exported, and not redacted.
- An object is a JSON object whatever its keys are, as `json_encode()` writes it, also
  when something was masked in it: a masked collection with list keys is an
  `ArrayObject` of its masked elements. 7.1.0 made it an array, so one field was an
  object in one line and a list in another, which a log store that fixes the type of a
  field refuses. `SplFixedArray` is a list in both cases, because PHP writes it so.
- "Exceptions … define their own form" was wrong for exceptions: `json_encode()` writes
  `{}`, and the log lost the message and the place. `JsonFormatter` writes the class,
  the message, the code, the file, the line, at most 50 calls without their arguments,
  the public properties and the previous exception. It masks the text and the
  properties with the built-in rule, and with the patterns it is given. The masking is
  there and not in `RedactionProcessor`, which would have to replace the exception: a
  handler that reports it somewhere needs the exception itself.
- Nothing in a context keeps an entry out of the log any more. What JSON cannot hold is
  named: a resource, `INF`, `NAN`, an enum without a value, an object that refers back
  to itself, and one whose `jsonSerialize()` throws.

The first two change what an exporter or a handler of an application receives. They are
exceptions to KaririCode Specification 4.11.0 §32.3, made to correct wrong results, and
the README names them.
