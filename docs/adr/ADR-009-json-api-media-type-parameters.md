# ADR-009 — The JSON:API Media Type Parameters

**Status:** Accepted (2.1.0)
**Date:** 2026-12-18

## Context

JSON:API 1.1 gives its media type, `application/vnd.api+json`, two
parameters, `ext` (the extensions applied) and `profile` (the profiles
applied), and fixes how a server reads them, apart from the rules of RFC
9110 the negotiator follows:

- In Accept, an instance of the media type with a parameter other than
  `ext` or `profile` is ignored; when every instance is ignored, or names
  an extension the server does not apply, the answer is 406.
- A profile the server does not recognize is ignored; the client asked
  for it, but the representation does not depend on it.
- In Content-Type, a parameter other than `ext` or `profile`, or an
  extension the server does not apply, is 415.

2.0 read JSON:API with RFC 9110's rule alone: a range matches when the
type has every parameter the range names. That ignored instances with
other parameters and refused extensions, as JSON:API asks, but it also
refused `profile`, so a client that asked for a profile got 406 instead of
the representation. `JsonBody` read the JSON:API content of any
parameters through the `+json` suffix, including a charset and
extensions it does not apply.

## Decision

- A JSON:API media range does not name its `profile`, nor an `ext` that
  holds no extension. Any other parameter it names, an `ext` with an
  extension included, has to match, and the offered type has none, so the
  instance is ignored. The rule sits in `MediaRange`, the one place that
  matches ranges, and applies only to `application/vnd.api+json`.
- `JsonBody`, when it takes JSON:API content at all, refuses a
  Content-Type with a parameter other than `ext` and `profile`, or with an
  extension, with 415 and `Accept: application/vnd.api+json` (4501, a new
  named constructor `UnsupportedMediaTypeException::jsonApiParameters()`).
  A reader that does not take JSON:API refuses it as any other type.
- The package applies no extension and no profile; the Content-Type it
  writes for JSON:API stays without parameters, as JSON:API asks when none
  is applied.

## Consequences

### Positive

- A JSON:API client that asks for a profile gets the representation, and
  one that sends parameters the server does not read learns why in the
  415.

### Negative

- An API that applies a JSON:API extension, such as Atomic Operations,
  cannot offer it through `Responder`: extensions need a format of their
  own, which kariricode/hateoas does not render.
- A request with `charset=utf-8` on JSON:API content, which plain JSON
  takes, is now 415, as JSON:API asks. A client that sent it gets an
  error it did not get with 2.0.

## Alternatives Considered

- **Leave the rule to the handler.** Rejected: negotiation happens in
  `Responder` and `JsonBody`, before the handler sees the request.
- **A list of parameters to ignore, per offered type, in `Negotiator`.**
  Rejected for now: JSON:API is the one format of the package with such
  parameters, and the setting would be API for one case.

## References

- JSON:API 1.1, "Content Negotiation", "Extensions" and "Profiles"
  (https://jsonapi.org/format/1.1/).
- RFC 9110 §12.5.1, §15.5.7, §15.5.16.
- ADR-002; ADR-003.
