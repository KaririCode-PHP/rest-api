# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- `kariricode/contract` ^3.0 is required, and 2.x is no longer accepted. This package used none of the types
  that 3.0 removes, so nothing else changes with it. While another package of a project asks for 2.x,
  Composer keeps the release before this one.

### Documentation

- The README, under *Compatibility*, and ADR-010 name the limits of a JSON Patch,
  new in 2.4.0, as the one exception to the compatibility promise.
- SECURITY.md says why each runtime dependency is needed, and names
  `devkit.lock`, the committed lock of the toolchain.

## [2.4.0] — 2026-12-28

### Security

- `kariricode/hateoas` ^3.2 is required. `JsonApiBody` reads a document with its
  `JsonApiReader`, which in 3.1 could need far more memory and time than the size
  of the document. In 3.2 the work grows with that size. The update is all you
  need: `maxBytes` and the other limits stay as they were.
- `PatchBody` limits the work that a patch asks for, not only its size. The
  operations of a JSON Patch have limits together, far above what a client
  needs to change a resource ([Limits](README.md#limits)); a patch beyond them
  is a 422, `UnprocessablePatchException::beyondTheLimits()` with the code
  `REST_4508`. A merge patch takes time that grows with its size. Every version
  from 2.1.0 to 2.3.1 is concerned: update if your API takes PATCH.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  The other KaririCode packages of the application have to accept 3.0 too, as `kariricode/http` does from
  6.3.0 on; `composer update kariricode/rest-api --with-all-dependencies` chooses such versions.
- For the development of this package only: the fail-closed test group also covers the preconditions, the
  request bodies, the limits of the Accept field and forged cursors; the cognitive complexity of a method
  is at most 15 by the rule of DevKit (Specification 4.10.1, E-099); and CI verifies the installers against
  their signed tag, source commit, PHAR digest and attestation.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Fixed

- Reading a declared Content-Length no longer needs ext-ctype, which
  `composer.json` never required.

### Documentation

- The docblocks of the precondition exceptions and the comment in the recipe
  name every condition and status the code answers.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* says what a required
  precondition accepts, which tag `Responder` writes and what a cursor reveals.

## [2.3.1] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [2.3.0] — 2026-12-19

### Added

- Typed cursor scopes and audiences, a rotating key ring and HTTP support
  on both edges (ADR-014, ADR-015). String scopes remain supported.
- Request readers reject a stalled stream before EOF with REST_4503.
- Devkit 1.9.2 checks the declared Specification 4.8.1.

- Page cursors (ADR-013, SPEC-001 §7.1): `Cursors` issues the cursors of a
  keyset walk, HMAC-SHA-256 seals over integer sort keys, a keyed tag of
  the scope and an expiry, and reads them back, refusing a text longer
  than 512 characters before decoding it, a broken seal, another shape,
  another scope and an expired cursor. `RequestCursor` reads `page[after]`
  or `page[before]` of the JSON:API "Cursor Pagination" profile, refuses a
  range, gives the rest of the query to the query reader and writes the
  hrefs of `next` and `prev`. `Cursor` and `CursorEdge` carry what it
  reads. This is the HTTP gate of kariricode/query-filter ADR-008.
- `InvalidCursorException`, REST_4509, 400: `notIssued()`,
  `ofAnotherScope()`, `expired()`, `rangeNotSupported()`; and
  `RestConfigurationException::cursorSettings()` and `cursorKeys()`.
- A recipe for `kcli add rest-api`: `config/packages/rest-api.php` puts
  `RestProblemMiddleware` in the HTTP pipeline of an application that
  `kcli new` created, and `kcli make:resource` writes resources on the parts
  of the package.

## [2.2.0] — 2026-12-18

HAL-FORMS and the reading of JSON:API documents, on kariricode/hateoas
3.1.0 (ADR-012). Nothing a 2.1 caller uses is removed or renamed.

### Added

- `Format::HalForms` (`application/prs.hal-forms+json`): `Responder`
  writes the forms of a resource or a collection as HAL-FORMS
  `_templates`, with the curies of its HAL renderer, and a representation
  without forms as HAL under `application/hal+json` (ADR-012).
- `Core\JsonApiBody`: the content of a request as a JSON:API document,
  read into kariricode/hateoas `Resource` objects (`resource()`,
  `resources()`) within the limits of `JsonBody`, with 415 for another
  media type, a parameter but `ext` and `profile`, or an extension
  (ADR-012). `RestApiServiceProvider` binds one.
- ADR-012.

### Changed

- `Responder` offers HAL, HAL-FORMS, JSON:API and JSON by default: a
  client that names no format still receives HAL.
- Requires kariricode/hateoas ^3.1.
- `Negotiator` scores each offered type in one pass, without sorting, and
  a media range matches its type and subtype without further calls; the
  choices do not change. With a fourth format offered, the request lane
  counts 13,353,876 instructions under OPcache against 13,720,180 for
  2.1.0, and 14,747,040 under the JIT against 16,462,499, both on PHP
  8.4.29.
- docs/README.md lists ADR-008 to ADR-012 and the parts 2.1.0 added.

## [2.1.0] — 2026-12-18

Caching, PATCH, the JSON:API media type parameters, and discovery
(ADR-008 to ADR-011). Nothing a 2.0 caller uses is removed or renamed.

### Added

- `ValueObject\CachePolicy` (`noStore()`, `revalidate()`, `fresh()`,
  `private` when asked): `Responder::ok()` and `created()` take one and
  write its Cache-Control; the 304 of `ok()` repeats it next to ETag and
  Vary (RFC 9110 §15.4.5) (ADR-008).
- `Responder::accepted()`: 202 with the status of work still running, its
  monitor as Location and Content-Location, and Retry-After when given;
  `Responder::noContent()`: 204, with the ETag when given (ADR-008).
- `Core\PatchBody` and `Enum\PatchFormat`: PATCH with JSON Merge Patch
  (RFC 7396) and JSON Patch (RFC 6902), read within the limits of
  `JsonBody`, with the statuses of RFC 5789 §2.2; new codes 4507
  (`MalformedPatchException`, 400), 4508 (`UnprocessablePatchException`,
  422) and 4521 (`PatchConflictException`, 409), and
  `UnsupportedMediaTypeException::notAPatch()` (415 with Accept-Patch)
  (ADR-010). `RestApiServiceProvider` binds a `PatchBody`.
- `Integration\Http\DeprecationMiddleware`: Deprecation (RFC 9745),
  Sunset (RFC 8594) and the deprecation link on the routes it guards
  (ADR-011).
- `Integration\Http\ApiCatalog`: the API catalog at
  `/.well-known/api-catalog` (RFC 9727), a linkset of the APIs of the host
  and their service-desc, service-doc, service-meta and status links, with
  a strong ETag (ADR-011).
- `UnsupportedMediaTypeException::jsonApiParameters()` and the
  `RestConfigurationException` rules of the new parts.

### Changed

- A JSON:API Accept range no longer names its `profile`, which a server
  that does not recognize it ignores, nor an `ext` without extensions: a
  client that asks for a profile gets the representation instead of 406
  (ADR-009).
- `JsonBody` refuses JSON:API content with a media type parameter other
  than `ext` and `profile`, `charset` included, or with an extension, with
  415 (ADR-009). Plain JSON keeps its charset.
- The reading of request content moves to the internal `Core\Content`,
  which `JsonBody` and `PatchBody` share; the rules do not change.
- The request lane counts fewer instructions: 13,720,180 under OPcache
  against 13,801,065 for 2.0.0, and 16,462,499 under the JIT against
  19,704,499, both on PHP 8.4.29. The committed baseline, of PHP 8.4.28,
  is refreshed on the reference build.

### Fixed

- The README and ADR-004 named kariricode/http ^5.0 and kariricode/hateoas
  ^2.0; `composer.json` requires ^6.0.1 and ^3.0.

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

[2.2.0]: https://github.com/KaririCode-PHP/rest-api/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/KaririCode-PHP/rest-api/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/KaririCode-PHP/rest-api/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/KaririCode-PHP/rest-api/releases/tag/v1.0.0
