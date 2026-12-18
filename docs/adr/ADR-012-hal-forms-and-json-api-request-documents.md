# ADR-012 — HAL-FORMS and JSON:API Request Documents

**Status:** Accepted (2.2.0)
**Date:** 2026-12-18

## Context

A REST client learns the next state transitions from the representations
it receives (Fielding 2000 §5.1.5). HAL gives it links, but not the
request a link takes: the method, the content type and the fields of a
POST or a PATCH stayed in documentation agreed out of band.
kariricode/hateoas 3.1.0 adds forms to `Resource` and `ResourceCollection`
and `HalFormsRenderer`, which writes them as the `_templates` of HAL-FORMS
under `application/prs.hal-forms+json`, and as plain HAL when a
representation has none, since HAL-FORMS makes `_templates` a required
member (kariricode/hateoas ADR-008).

On the way in, a POST or a PATCH of a JSON:API API carries a document
whose primary data is a resource object. `JsonBody` gave the handler the
decoded array, and each handler walked `data`, `attributes` and
`relationships` and checked the rules of the document itself.
kariricode/hateoas 3.1.0 adds `JsonApiReader`, which reads a document into
`Resource` objects and refuses one out of the rules of JSON:API with
HA_4445, a failure of the Protocol family (kariricode/hateoas ADR-009).

## Decision

- `Format::HalForms`, `application/prs.hal-forms+json`. `Responder`
  offers by default HAL, HAL-FORMS, JSON:API and JSON, in that order: a
  client that names no format, or `*/*`, keeps receiving HAL, and one that
  prefers HAL-FORMS receives the forms.
- The HAL-FORMS renderer is built on the responder's HAL renderer, so both
  write the same curies. A representation without forms is written as HAL
  with `Content-Type: application/hal+json`: RFC 9110 §12.5.1 lets a
  server send a representation the Accept field does not list rather than
  406, a HAL-FORMS document without `_templates` would not be one, and
  HAL is the format HAL-FORMS extends. The ETag and Vary are those of what
  is written.
- `Core\JsonApiBody` reads the content of a request as a JSON:API document
  within the limits of `JsonBody` (1 MiB and a depth of 64 by default) and
  gives the resources the reader reads: `resource()` the one resource
  object of a POST or a PATCH, `resources()` a list. The Content-Type
  must be `application/vnd.api+json`, without a parameter but `ext` and
  `profile` and without an extension, as ADR-009 reads JSON:API 1.1;
  otherwise 415 (4501). A content coding is 415 (4505), content beyond the
  limit 413 (4502), and content that is not a JSON object or array within
  the depth 400 (4503).
- A document that does not read throws the reader's HA_4445 unchanged:
  `RestProblemMiddleware` lets it through, and kariricode/http's
  `ProblemDetailsMiddleware` answers its Protocol family with 400.
- `RestApiServiceProvider` binds a `JsonApiBody`.

## Consequences

### Positive

- A client learns from a representation how to send a change: the method,
  the content type and the fields, with their rules.
- A JSON:API handler receives the model it writes its responses with,
  read and checked by the same package.

### Negative

- kariricode/hateoas ^3.1 is required.
- HAL-FORMS is a working draft of its author, with a `prs.` media type;
  its rules may change, and kariricode/hateoas follows them.
- A client that asks only for HAL-FORMS, of a representation without
  forms, receives HAL rather than 406.
- `JsonApiBody` does not compare the resource object with the route: the
  handler checks its `type` and, for a PATCH, its `id` against the
  endpoint, and answers 409 when they differ, as JSON:API 1.1 asks.

## Alternatives Considered

- **HAL-FORMS as the first format.** Rejected: a client that names no
  format would receive a draft media type in the `prs.` tree; HAL stays
  the default and the forms go to the clients that ask for them.
- **406 for HAL-FORMS without forms.** Rejected: the client asked for a
  format whose base it reads, and RFC 9110 lets the server send it.
- **JSON:API through `JsonBody` alone.** Kept for the decoded array
  (ADR-009); rejected as the only way, since each handler would repeat the
  reading of the document and its rules.

## References

- M. Amundsen, *The HAL-FORMS Media Type*, working draft
  (https://rwcbook.github.io/hal-forms/), §2, §3.
- JSON:API 1.1 (https://jsonapi.org/format/1.1/): "Content Negotiation",
  "Creating Resources", "Updating Resources".
- RFC 9110 §12.5.1, §15.5.16; RFC 9457 §3.
- R. T. Fielding, *Architectural Styles and the Design of Network-based
  Software Architectures*, 2000, §5.1.5.
- kariricode/hateoas ADR-008; kariricode/hateoas ADR-009.
- ADR-002; ADR-004; ADR-009.
