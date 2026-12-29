# ADR-026: A Name Made of Parts Stands for One Thing

**Status:** Accepted
**Date:** 2026-12-29 (records a decision of 7.1.0, 2026-12-28)
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

This package makes some names from parts. In 7.0.0, two kinds of them could
stand for two things:

- `MetricRegistry` keeps a series under a key made of its name and its labels,
  as in `requests{a=b,c=d}`. One label `a` with the value `b,c=d` gave the same
  key as the two labels `a` and `c`, and both were added up in one counter,
  gauge or histogram.
- `FileHandler` names a file `<channel>-<date>.log`, and `rotate()` looked for
  `<channel>-*.log`. Rotating `app` also deleted the old files of a channel such
  as `app-http`.

## Decision

- When the name or the value of a label holds `,` or `=`, the key is escaped and
  in square brackets, as in `requests[a=b%2Cc%3Dd]`. Every other key stays as it
  was, and exporters write the labels as before.
- `rotate()` deletes only files whose name is the channel, a hyphen and a date,
  as the handler writes it.
- Both are exceptions to the compatibility promise, to correct wrong results:
  7.0.0 found such a series under the other key, and rotated more than one
  channel in one call. KaririCode Specification 4.11.0 §32.3 does not allow a
  minor version to narrow what it accepts, and the README names both under
  *Compatibility*. They did not wait for 8.0, because until then a metric could
  count two series as one, and a rotation could delete the log of another
  channel.

## Consequences

- Code that looks for a series in a `MetricSnapshot` compares its `labels`, not
  its key.
- A scheduled job calls `rotate()` once for each channel. Any other file in the
  directory stays.

## References

- ADR-010 (labels are sorted before storage), ADR-016 (`MetricSnapshot`);
  SPEC-001 §6, §7.
