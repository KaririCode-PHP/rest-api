# ADR-005 — Exceptions and the REST Code Block

**Status:** Accepted
**Date:** 2026-12-17

## Context

Each convention of the package ends, when the client gets it wrong, in a
status of its own: 406, 415, 413, 400, 412 or 428. kariricode/exception
classifies a failure by its family, and kariricode/http's
`ProblemDetailsMiddleware` answers by family: a Protocol failure with 400,
a Conflict with 409, a Configuration fault with 500. That is right for the
family and too coarse for these conventions: a client that sent XML needs
415 and the media types the API reads. Codes come from the registry of
record, `CODE-BLOCKS.md` of kariricode/exception, one block per package.

## Decision

- The package claims block 4500–4599 under the prefix REST, registered in
  `CODE-BLOCKS.md` of kariricode/exception 2.1.10: 4500–4519 for a request
  the API cannot serve as it was sent, 4520–4539 for a precondition that
  does not hold, 4570–4599 for a setting of the package. A code is never
  renumbered or reused.
- Every exception implements `RestException`, which carries its
  `errorCode`, the HTTP `status` that answers it, and the header fields that
  answer needs. Each extends the base of its family:
  - `RequestRejectedException` (Protocol): 406, 415, 413, 400 and 428;
  - `PreconditionFailedException` (Conflict): 412, since the resource
    changed under the client;
  - `RestConfigurationException` (Configuration): a setting out of its
    rules, answered with 500.
- Exceptions are built only through named constructors. A message names
  the rule and the server's own values, never what the client sent
  (Specification E-047).
- `RestProblemMiddleware` answers a `RestException` with a client status
  as RFC 9457 problem details, with its exact status and headers. It takes
  `detail` and `code` from kariricode/exception's `Failure`, so a failure
  shows the text its family allows: a Conflict shows its family's text,
  never its own (CWE-209). Everything else, a setting of the package
  included, goes on to the layers around it, such as
  `ProblemDetailsMiddleware`.

## Consequences

- One `catch (RestException)` covers the package, and the status travels
  with the exception, wherever it is caught.
- Piped inside `ProblemDetailsMiddleware`, the API answers these statuses
  exactly and every other failure as before, with the same document shape.
- The registry row is checked against the installed kariricode/exception
  on every run (CodeBlockRegistryTest).

## Alternatives Considered

- **A family per status.** Rejected: the families are kariricode/exception's,
  and each status here belongs to an existing one.
- **Mapping statuses inside `ProblemDetailsMiddleware`.** Rejected: it would
  have to know this package's codes.
- **Showing the 412's own text.** Rejected: `Failure` decides what a
  Conflict may show, for every package alike.

## References

- RFC 9457, Problem Details for HTTP APIs: https://www.rfc-editor.org/rfc/rfc9457
- RFC 9110, §15.5; RFC 6585, §3.
- kariricode/exception, `CODE-BLOCKS.md` and `Failure`:
  https://github.com/KaririCode-PHP/exception
- MITRE CWE-209: https://cwe.mitre.org/data/definitions/209.html
- KaririCode Specification 4.6.0, E-047.

## Amendment (2.0.0, 2026-12-18)

ADR-006 gives each code its own final class. `RequestRejectedException`
becomes an interface of 4500–4506 with seven final classes;
`PreconditionFailedException` and `RestConfigurationException` stay final
classes of one code each, with one named constructor per rule. The block,
its layout, the families, the statuses and the header fields stay as this
record decided.
