# ADR-010 — PATCH With JSON Merge Patch and JSON Patch

**Status:** Accepted (2.1.0)
**Date:** 2026-12-18

## Context

PATCH applies a set of changes, described by a patch document, to the
resource (RFC 5789 §2). The changes need a format the server and the
client both know, named by the Content-Type; the server lists the formats
it takes in Accept-Patch (§3.1) and answers the mistakes of a patch with
statuses of their own (§2.2): 415 for a format it does not take, 400 for
a document that does not parse, 409 for a patch the current resource does
not allow, 422 for a change that would leave the resource invalid.

JSON has two patch formats. JSON Merge Patch (RFC 7396) sends the part of
the document that changes; null removes a member, and an array replaces
an array. JSON Patch (RFC 6902) sends a list of operations, `add`,
`remove`, `replace`, `move`, `copy` and `test`, at JSON Pointer locations
(RFC 6901), applied all or none.

2.0 read only JSON content. A handler that took PATCH read the document
with `JsonBody`, which decodes objects as PHP arrays, so `{}` (change
nothing) and `[]` (replace with an empty array) came out the same, and
wrote the merge or the operations itself.

## Decision

- `Core\PatchBody` reads the content of a PATCH as one of the formats it
  is given, `Enum\PatchFormat::Merge` and `PatchFormat::Json` by default,
  chosen by the Content-Type in UTF-8, and applies it to the resource the
  handler passes, which is held as json_decode reads it with associative
  arrays. It returns the result in the same shape; the handler checks the
  rules of the resource on it and stores it.
- The content is read as `JsonBody` reads it: no content coding, within
  `maxBytes` and `maxDepth`. The reading moves to an internal `Content`
  class that both use; the patch is decoded with its objects as
  `stdClass`, so a merge patch tells `{}` from `[]`, and a test tells an
  object from an array.
- JSON Patch: the whole document is read against the grammar before any
  operation runs, so a malformed one is 400 whatever the resource holds.
  The operations then run in order; the first that fails stops the patch,
  and since PHP arrays are values, the caller's resource never holds half
  a patch. Members an operation does not define are ignored (§4).
- The statuses of RFC 5789 §2.2, with three new codes:
  - 415 (4501, `UnsupportedMediaTypeException::notAPatch()`) with
    Accept-Patch and Accept listing the formats;
  - 400 (4507, `MalformedPatchException`, Protocol): not an array of
    operation objects, an operation without the members its `op` needs, a
    `path` or `from` that is not a JSON Pointer, a move into its own
    children;
  - 409 (4521, `PatchConflictException`, Conflict): a location that does
    not exist, an index out of range, a test that does not hold. It sits
    with 412 in 4520–4539: in both, the resource is not in the state the
    client assumed;
  - 422 (4508, `UnprocessablePatchException`, Validation): a result that
    is not an object or array, from a scalar merge patch or a JSON Patch
    that replaces or removes the whole document.
  The position of the failed operation is typed data (`$operation`); the
  messages are fixed (E-073).
- `PatchBody::$mediaTypes` lists the formats for Accept-Patch, which
  kariricode/http's `RouterRequestHandler` adds to the 204 of OPTIONS.

## Consequences

### Positive

- A PATCH handler is three lines: read the resource, `apply()`, store the
  result; every mistake of the client has its status.
- The RFC 7396 and RFC 6902 appendix examples run as tests.

### Negative

- PHP arrays cannot tell an object whose member names are 0 to n-1, in
  order, from an array, nor an empty object from an empty array. The
  resource is read the way json_encode would write it: such an object as
  an array, the empty array as an object (an add of "-" to it appends). A
  merge patch that creates `{"0": …}` comes back as an array.
- A JSON object with a member named twice keeps the last one, as
  json_decode does; RFC 6902 Appendix A.13 asks for an error, which
  json_decode cannot report.
- The 409 shows its family's text, not which test failed: the Conflict
  family keeps its own words from the client (ADR-005). `$operation` is
  for the logs.

## Alternatives Considered

- **Leave PATCH to the handler with `JsonBody`.** Rejected: the merge
  cannot be written correctly on associative arrays, and every handler
  would write the operations and their errors again.
- **A dependency for JSON Patch.** Rejected: the operations and the
  pointer are a few hundred lines with the RFC examples as tests, and the
  errors have to be the package's own exceptions.
- **Apply the operations as they are read.** Rejected: a malformed
  document would answer 409 or 400 depending on the resource.

## References

- RFC 5789 §2, §2.2, §3.1; RFC 7396 §2, §3, Appendix A; RFC 6902 §3,
  §4, §5, Appendix A; RFC 6901 §3, §4; RFC 9110 §15.5.10, §15.5.16,
  §15.5.21.
- ADR-003; ADR-005; ADR-006.

## Amendment — 2.4.0 (2026-12-28)

`maxBytes` and `maxDepth` limit the text of a patch, not the work that it asks
for. Since 2.4.0 the operations of one JSON Patch have limits together, which
the README lists under *Limits*, and a patch beyond them is 422 (4508,
`UnprocessablePatchException::beyondTheLimits()`). What an operation writes is
measured as JSON, so a value that JSON cannot hold, such as a NAN of the
resource, gives the same answer.

2.3.1 applied such a patch, so this narrows what `apply()` accepts. KaririCode
Specification 4.11.0 §32.3 does not allow that within a major version, and makes
no exception for security. It is therefore an exception of this package, and the
README names it under *Compatibility*. It does not wait for 3.0, because until
then one request could take the memory or the time of a process. A patch that
changes a few members of a resource stays far below the limits.
