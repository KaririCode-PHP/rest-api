# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: each failure has its own
final class (ADR-006), an instruction lane keeps the work of a handler's
requests (ADR-007), and the service provider is declared for the
framework's discovery. Negotiation, responses, conditional requests, request
content and problem details behave as before. The README's "Upgrading from
1.x" maps every 1.x named constructor.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-006):
  `RequestRejectedException` becomes an interface of 4500–4506, implemented
  by `NotAcceptableException`, `UnsupportedMediaTypeException`,
  `ContentTooLargeException`, `MalformedContentException`,
  `PreconditionRequiredException`, `UnsupportedContentCodingException` and
  `MalformedPreconditionException`, so a `catch` of it keeps working.
- **Breaking:** `RequestRejectedException::malformedContent($rule)` and
  `RestConfigurationException::invalidSetting($setting, $rule)`, which took
  the rule as text, give way to one named constructor per rule.
- **Breaking:** requires kariricode/http ^6.0.1 and kariricode/hateoas
  ^3.0.
- The media types the messages of 4500 and 4501 name are quoted, and the
  media types, limits and header fields of a failure are typed data
  (`$available`, `$accepted`, `$limit`, `$field`).
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The lock moves to kariricode/contract 2.17.1, kariricode/exception
  2.2.1, kariricode/hateoas 3.0.0, kariricode/http 6.0.1 and
  kariricode/router 6.0.1.

### Added

- `RestApiServiceProvider` is declared under `extra.kariricode.providers`
  of composer.json, so kariricode/framework 6.1 boots it when the package
  is installed; an application that builds it with its own parts passes
  that instance, which takes the place of the declared class.
- An instruction lane (§13.4, E-078; ADR-007): `rest-api-request` serves
  100 requests, half reads negotiated and rendered as HAL with their ETag,
  half updates with If-Match and a JSON body, in the `opcache` and `jit`
  modes, through `composer perf-cachegrind`.
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php` keep the
  exceptions to §8.4 and the test names to §19.8 on every run;
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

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
