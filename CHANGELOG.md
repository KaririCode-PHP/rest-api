# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] — 2026-12-17

The first release: the HTTP conventions of a REST API, by RFC 9110, as
parts a handler calls, on kariricode/http and kariricode/hateoas.

### Added

- `Negotiator`, `MediaType`: proactive negotiation over the Accept header,
  the most specific range giving each type its weight; a header beyond its
  limits or out of the grammar is disregarded
  ([ADR-002](docs/adr/ADR-002-content-negotiation-by-rfc-9110.md)).
- `Responder`: 200, 304 and 201 responses in HAL, JSON:API or JSON
  (`Format`), with `Content-Type`, `Vary: Accept`, a strong `ETag` of the
  content and `Last-Modified`; 406 when no format is acceptable.
- `Preconditions`, `EntityTag`, `Outcome`: If-Match, If-None-Match,
  If-Modified-Since and If-Unmodified-Since in the order of RFC 9110
  §13.2.2, with 428 for a change without a precondition when it is
  required (RFC 6585)
  ([ADR-003](docs/adr/ADR-003-preconditions-and-content-are-read-strictly.md)).
- `JsonBody`: request content as a JSON object or array, of the media
  types allowed, in UTF-8, without a coding, within a byte limit counted
  as it is read and a depth limit.
- `RestProblemMiddleware`: the client errors of the package as RFC 9457
  problem details, with their exact status and header fields.
- `RequestPageLinks`: the links of a page on the request's path and query.
- `RestApiServiceProvider`: one setup of the parts, bound into a
  kariricode/contract container.
- `RestCode` and three exceptions on the families of kariricode/exception,
  with the codes of block 4500–4599, prefix REST
  ([ADR-005](docs/adr/ADR-005-exceptions-and-the-rest-code-block.md)).
- The conformance suite: Specification 4.6.0 over `src/`, named arguments
  (§30), the project structure (§31) and the code block registry.

[1.0.0]: https://github.com/KaririCode-PHP/rest-api/releases/tag/v1.0.0
