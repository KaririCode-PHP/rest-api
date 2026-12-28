# SPEC-001 — kariricode/rest-api 2.x

**Status:** Accepted
**Date:** 2026-12-19 (first written 2026-12-17; 2.1.0 adds §5.1 and the
rules of ADR-008 to ADR-011; 2.2.0 adds §5.2 and the rules of ADR-012; 2.3.0 adds §7.1 and the rules of ADR-013 to ADR-015)
**Specification:** KaririCode Specification 4.11.0, ARFA 1.3 level 1

The normative behaviour of the package. "MUST" and "MUST NOT" are used as in
RFC 2119; each rule names the test class that checks it.

## 1. Scope

The package holds the HTTP conventions a REST API applies between
kariricode/http and kariricode/hateoas: it negotiates the representation,
writes it with its validators, evaluates conditional requests, reads JSON
content within limits, and answers the client errors of these conventions
as problem details. It follows these editions:

| Document | Edition | Used for |
|---|---|---|
| RFC 9110, HTTP Semantics | June 2022 | negotiation, validators, conditional requests, dates, statuses |
| RFC 6585 | April 2012 | 428 Precondition Required |
| RFC 9457, Problem Details for HTTP APIs | July 2023 | the error document |
| RFC 8259, JSON | December 2017 | request content |
| RFC 6839 | January 2013 | the `+json` structured syntax suffix |
| draft-kelly-json-hal-11; JSON:API | October 2023; 1.1 | the formats, written by kariricode/hateoas; JSON:API's `ext` and `profile`, and its request documents |
| HAL-FORMS | working draft, last updated September 2025 | the forms of a representation (`application/prs.hal-forms+json`) |
| RFC 9111, HTTP Caching | June 2022 | the cache policy |
| RFC 5789; RFC 7396; RFC 6902; RFC 6901 | March 2010; October 2014; April 2013; April 2013 | PATCH, JSON Merge Patch, JSON Patch, JSON Pointer |
| RFC 9745; RFC 8594 | March 2025; May 2019 | Deprecation, Sunset |
| RFC 9727; RFC 9264; RFC 8631 | June 2025; July 2022; July 2019 | the API catalog, linksets, service-desc and its relations |
| JSON:API "Cursor Pagination" profile; RFC 2104; RFC 4648 | as published; February 1997; October 2006 | page cursors: `page[after]`, `page[before]`, their seal and their encoding |

The package does not route, persist, authorize, validate business rules or
send responses: a handler calls its parts and returns the response they
write (ADR-001).

## 2. Types

| Type | Tier | Role |
|---|---|---|
| `Core\Negotiator` | `@api` | proactive negotiation over the offered media types |
| `Core\Responder` | `@api` | 200, 304, 201 or 202, negotiated, with Content-Type, Vary, ETag, Last-Modified and Cache-Control; 204 |
| `Core\JsonBody` | `@api` | the content of a request as a JSON object or array |
| `Core\JsonApiBody` | `@api` | the content of a request as a JSON:API document, read into resources |
| `Core\PatchBody` | `@api` | the patch document of a PATCH, applied to the resource |
| `Core\Content`, `Core\JsonPatch` | `@internal` | the reading JsonBody and PatchBody share; the operations of JSON Patch |
| `Core\Preconditions` | `@api` | the preconditions of a request: evaluated, or asserted |
| `Core\AcceptHeader`, `Core\HttpDate` | `@internal` | the readers of the Accept field and of HTTP dates |
| `ValueObject\MediaType` | `@api` | a media type: type, subtype, parameters |
| `ValueObject\EntityTag` | `@api` | an entity tag, strong or weak |
| `ValueObject\CachePolicy` | `@api` | the Cache-Control a response carries |
| `ValueObject\MediaRange`, `ValueObject\EntityTags` | `@internal` | a range of Accept; the tags of If-Match and If-None-Match |
| `Enum\Format` | `@api` | HAL, HAL-FORMS, JSON:API and JSON, by their media types |
| `Enum\Outcome` | `@api` | what the preconditions decide |
| `Enum\PatchFormat` | `@api` | JSON Merge Patch and JSON Patch, by their media types |
| `Integration\Http\RestProblemMiddleware` | `@api` | the client errors of the package as problem details |
| `Integration\Http\RequestPageLinks` | `@api` | the links of a page on the request's path and query |
| `ValueObject\CursorAudience` | `@api` | server-authorized tenant, principal and grants |
| `ValueObject\CursorScope` | `@api` | audience and effective collection query bound to one walk |
| `Core\CursorKeyRing` | `@api` | one issuer and a bounded rotation window |
| `Core\Cursors` | `@api` | page cursors, issued sealed, scoped and dated, and read back or refused |
| `ValueObject\Cursor` | `@api` | the keys of the row a cursor falls on, and the edge the page is read from |
| `Enum\CursorEdge` | `@api` | after or before a cursor, as `page[after]` and `page[before]` |
| `Integration\Http\RequestCursor` | `@api` | the cursor of a request, the query without it, and the hrefs of `next` and `prev` |
| `Integration\Http\DeprecationMiddleware` | `@api` | Deprecation, Sunset and the deprecation link on the responses of the routes it guards |
| `Integration\Http\ApiCatalog` | `@api` | the API catalog of the host at `/.well-known/api-catalog` |
| `Provider\RestApiServiceProvider` | `@api` | binds one setup of the parts into a container |
| `Exception\RestCode`, the marker `RestException`, the interface `RequestRejectedException` and thirteen final exceptions, one per code | `@api` | §8 (ADR-006) |

Every type but the exceptions is `final readonly`; nothing holds static
state. Settings are checked in the constructors (SpecConformanceTest).

## 3. Content negotiation

- A media type MUST have a type and a subtype that are tokens (RFC 9110
  §5.6.2), neither `*`; parameter names MUST be tokens and values MUST
  hold no control character but a tab. Type, subtype and parameter names
  are kept in lower case; values as given, unquoted (MediaTypeTest).
- `MediaType::parse()` MUST return null for a field out of the grammar of
  §8.3.1, a range included; a quoted value keeps its commas and
  semicolons, and a parameter named twice keeps its first value
  (MediaTypeTest).
- An Accept field longer than 8 KiB, with more than 64 members, or with a
  member out of the grammar (a range `*/subtype`, a weight above 1 or with
  more than three decimals) MUST be disregarded as a whole; empty members
  of the list are skipped (NegotiatorTest).
- A weight MUST be read in thousandths from its digits: `1`, `1.`,
  `1.000` are 1000, `0.001` is 1 (NegotiatorTest).
- For each offered type, the most specific matching range gives the
  weight: a type, then its parameters, beat `type/*`, which beats `*/*`;
  of equally specific ranges, the highest weight counts. A range matches
  when every parameter it names has the same value in the type, compared
  without case. A weight of 0 or no matching range means not acceptable
  (NegotiatorTest).
- The type with the highest weight MUST be chosen, then the one a more
  specific range named, then the one offered first. Without an Accept
  field, or with one disregarded, the first offered type is chosen. When
  no offered type is acceptable, `negotiate()` returns null (NegotiatorTest).
- A negotiator MUST be given a list of `MediaType`, at least one, each
  essence once (4570) (NegotiatorTest).
- A JSON:API range (`application/vnd.api+json`) MUST NOT name its
  `profile`, nor an `ext` without extensions; any other parameter, an
  extension included, keeps the instance from matching, which JSON:API 1.1
  reads as ignoring it (ADR-009) (NegotiatorTest).

## 4. Responses

- `Responder` offers the formats it is given, in its order of preference:
  by default HAL, HAL-FORMS, JSON:API and JSON. A format MUST be a
  `Format`, each once, at least one (4570) (ResponderTest).
- `ok()` and `created()` MUST write the negotiated format as
  `Content-Type`, `Vary: Accept`, and an `ETag`, strong, of the content
  written. `ok()` writes `Last-Modified` as an IMF-fixdate when the handler
  gives the date; `created()` writes 201 with `Location` (ResponderTest).
- For a GET or a HEAD, `ok()` MUST evaluate the preconditions of the
  request against that ETag and date: a client that holds the
  representation gets 304 with the ETag and `Vary` and no content; an
  If-Match that does not hold gets 412. For other methods, `ok()` writes
  200 without evaluating them: the handler guarded the change before it
  made it (ResponderTest).
- When no format is acceptable, the response MUST be 406, naming the
  formats the resource has (4500) (ResponderTest).
- `ok()` and `created()` MUST write the `Cache-Control` of the
  `CachePolicy` they are given, and nothing without one; a 304 of `ok()`
  MUST carry it next to ETag and Vary (RFC 9110 §15.4.5) (ResponderTest).
  `CachePolicy` writes `no-store`, `no-cache` or `max-age=N`, with
  `private, ` in front when asked; N MUST be from 0 to 2^31 (4570)
  (CachePolicyTest).
- `accepted()` MUST write 202 with the negotiated status representation,
  its ETag and Vary, the monitor as `Location` and `Content-Location`, and
  `Retry-After` when given; a negative delay is 4570. `noContent()` MUST
  write 204 without content, with the ETag when given (ResponderTest).
- `Format::Json` writes the HAL object under `application/json`
  (ResponderTest).
- `Format::HalForms` MUST write the representation with its forms as
  HAL-FORMS, `_templates` at the root, with the curies of the responder's
  HAL renderer, under `application/prs.hal-forms+json`; a resource or a
  collection without forms MUST be written as HAL under
  `application/hal+json`, the ETag and Vary being those of what is
  written (RFC 9110 §12.5.1) (ADR-012) (ResponderTest).

## 5. Request content

- `JsonBody` MUST refuse a content coding other than none or `identity`,
  compared without case, with 415 and `Accept-Encoding: identity` (4505)
  (JsonBodyTest).
- The Content-Type MUST be one of the media types the reader is given, or,
  with `structuredSuffix` (the default), any `application/*+json`; its
  charset, when given, MUST be UTF-8. Otherwise 415 with `Accept` listing
  the media types (4501) (JsonBodyTest).
- A Content-Length beyond `maxBytes` MUST be refused before reading; a
  length beyond PHP's integers counts as the largest integer. The content
  MUST be refused once more than `maxBytes` bytes are read, whatever the
  header said. Both are 413 (4502). The stream is read from its start.
  An empty read before EOF MUST reject the body with 400 (4503), even
  when the prefix already parses as JSON
  (JsonBodyTest).
- The content MUST be a JSON object or array, valid UTF-8, nesting arrays
  and objects at most `maxDepth` levels, the root counted; an integer
  beyond PHP's range is read as a string. Otherwise 400 (4503)
  (JsonBodyTest).
- `maxBytes` MUST be 1 or more and `maxDepth` from 1 to 512; the media
  types MUST be a list of at least one that parses (4570) (JsonBodyTest).
- When the reader takes JSON:API content, a Content-Type with a parameter
  other than `ext` and `profile`, or with an extension, MUST be refused
  with 415 and `Accept: application/vnd.api+json` (4501) (ADR-009)
  (JsonBodyTest).

## 5.1. Patch documents

- `PatchBody` MUST read the Content-Type as one of the formats it is
  given, `application/merge-patch+json` and `application/json-patch+json`
  by default, with a charset, when given, of UTF-8; otherwise 415 with
  `Accept-Patch` and `Accept` listing the formats (4501). Content coding
  and limits are read as by `JsonBody` (4505, 4502, 4503) (PatchBodyTest).
- A merge patch MUST merge as RFC 7396 §2 says: an object merges member
  by member, null removes one, anything else replaces the target; the
  patch keeps `{}` apart from `[]` (PatchBodyTest).
- A JSON Patch MUST be read whole against RFC 6902 before any operation
  runs: not an array of objects, an operation without the members its
  `op` needs, a `path` or `from` that is not a JSON Pointer, or a move
  into its own children is 400 (4507). The operations MUST then run in
  order, ignoring members they do not define; a location that does not
  exist, an index out of range or beyond the end, `-` outside an add, or
  a test that does not hold is 409 (4521), and no operation applies. A
  test compares numbers by value, objects without regard to member order,
  arrays in order (PatchBodyTest).
- The work of a JSON Patch MUST have limits, checked before each operation
  runs: 512 tokens in a `path` or `from`; 512 levels for a location with
  the value that the operation puts there; for all copies together, as
  many bytes, as JSON, as `maxBytes`, and at least 1 MiB; and for the bytes
  copied or moved and the members of the containers built again, 100 times
  that number. A patch beyond one of them is 422 (4508), and no operation
  applies. A merge patch MUST take time linear in its members
  (PatchBodyTest).
- A result that is not a JSON object or array MUST be 422 (4508). The
  formats and limits MUST be a list of `PatchFormat`, at least one, each
  once, and limits as `JsonBody`'s (4570) (PatchBodyTest).

## 5.2. JSON:API documents

- `JsonApiBody` MUST read the content as `JsonBody` does, within its
  `maxBytes` and `maxDepth` (1 MiB and 64 by default; 1 or more, the
  depth at most 512, else 4570): a content coding is 415 (4505), content
  beyond the limit 413 (4502), content that is not a JSON object or array
  within the depth 400 (4503) (JsonApiBodyTest).
- The Content-Type MUST be `application/vnd.api+json`, compared without
  case; anything else, an absent field and another `+json` type
  included, is 415 with `Accept: application/vnd.api+json` (4501). A
  parameter other than `ext` and `profile`, or an `ext` that names an
  extension, is 415 (4501); a profile is ignored (ADR-009)
  (JsonApiBodyTest).
- `resource()` MUST give the one resource object of the primary data, and
  `resources()` the resource objects of an array, as kariricode/hateoas's
  `JsonApiReader` reads them; a document that does not read is the
  reader's HA_4445, unchanged (ADR-012) (JsonApiBodyTest).

## 6. Conditional requests

- An entity tag MUST hold only `!`, `#` to `~` and bytes beyond ASCII
  (§8.8.3) (4570). `EntityTag::ofContent()` is the strong tag of the
  SHA-256 of the content, in base64url without padding. Strong comparison
  needs two strong, equal tags; weak comparison needs equal tags
  (EntityTagTest).
- An If-Match or If-None-Match field MUST be `*` or a comma-separated list
  of entity tags, `W/` in capitals, at most 64 in 8 KiB; empty members are
  skipped. Anything else MUST be refused with 400 (4506)
  (PreconditionsTest).
- `Preconditions` MUST evaluate, in this order (§13.2.2): If-Match,
  strongly, else If-Unmodified-Since, failing the request when the
  resource does not match or changed after the date; then If-None-Match,
  weakly, else If-Modified-Since for GET and HEAD, answering 304 for GET
  and HEAD and failing other methods when If-None-Match matches. `*`
  matches any current representation and nothing when the resource has
  none (PreconditionsTest).
- Dates MUST be read as IMF-fixdate, the RFC 850 form or asctime, and
  compared to the second; a value in none of them, or with a day of the
  week that is not its date's, is ignored. A two-digit year reads in
  1970–2069 (PreconditionsTest).
- A method compares as sent: `get` is not GET (§9.1) (PreconditionsTest).
- With `requireForUnsafe`, a PUT, PATCH or DELETE without If-Match,
  If-None-Match or a valid If-Unmodified-Since MUST give
  `Outcome::PreconditionRequired`; `assert()` throws 412 (4520) for a
  precondition that fails and 428 (4504) for one that is required
  (PreconditionsTest).

## 7. Problem details and integration

- `RestProblemMiddleware` MUST answer a `RestException` whose status is a
  client error with `application/problem+json`: `type` `about:blank`,
  `title` the reason phrase, `status`, and the `detail` and `code` that
  kariricode/exception's `Failure` gives, with the header fields the
  exception carries. Everything else MUST pass through unchanged
  (RestProblemMiddlewareTest).
- `RequestPageLinks` MUST write the links of kariricode/hateoas's
  `PageLinks` on the request's path, `/` when empty, keeping its query
  (RequestPageLinksTest).
- `RestApiServiceProvider` MUST bind the responder, the JSON reader, the
  preconditions, the problem middleware, the patch reader and the JSON:API
  reader it is given, and a `RequestPageLinks`, as instances
  (RestApiServiceProviderTest).
- `DeprecationMiddleware` MUST write `Deprecation: @<seconds>` on the
  response the handler returns, `Sunset` as an IMF-fixdate when given, and
  add a Link with `rel="deprecation"` to the policy when given, after the
  handler's own; a sunset before the deprecation is 4570 (ADR-011)
  (DeprecationMiddlewareTest).
- `ApiCatalog` MUST answer `application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"`
  with a first entry anchored at the catalog that names each API with
  `item`, then one entry per API with its links grouped by relation, each
  target with `href` and, when given, `type`, `title` and `hreflang` as an
  array; a Link with `rel="api-catalog"` to itself; a strong ETag, with
  304 for a client that holds it and 412 for an If-Match that does not
  hold; HEAD without content. APIs that are not a map of lists of
  non-templated `Link` are 4570 (ADR-011) (ApiCatalogTest).

## 7.1. Page cursors

- `Cursors` MUST seal every cursor it issues with HMAC-SHA-256 under a key
  of 32 bytes or more, and MUST refuse with `InvalidCursorException`
  REST_4509, naming the parameter: a text longer than 512 characters,
  before it is decoded; a text whose seal does not hold, compared in
  constant time; a payload of another shape; a cursor issued for another
  scope; a cursor read at or after its expiry. A cursor holds one to eight
  integer keys and lives 1 to 31536000 seconds; other settings are 4570
  (ADR-013) (CursorsTest).
- `RequestCursor` MUST read `page[after]` or `page[before]`, MUST refuse
  both together, MUST give the query reader everything but those two
  parameters, and MUST write the href of a `next` or `prev` link with the
  cursor on the request's path, `/` when empty, keeping its query
  (RequestCursorTest).
- The application writes the scope from the collection, the filter, the
  sort and the caller, the same when it issues a cursor and when it reads
  one; a cursor carries the sort keys of a row the client was sent, never
  a secret (ADR-013).
- A typed scope MUST bind the six fields in ADR-014. Only the filter may
  be empty. The application MUST authorize each request and derive these
  identities from trusted state. The canonical string and the typed scope
  MUST yield the same token with the same key, keys and time (CursorScopeTest).
- A ring MUST issue only with the active key. It MUST accept at most three
  retired verifiers in a list, enforce the original expiry and reject a token
  after removal of its sole key. Invalid settings raise 4570. Failed reads
  with the ring MUST return the same 4509 detail for a given edge regardless
  of expiry, scope or key (ADR-015, CursorKeyRingTest, RequestCursorTest).

## 8. Errors

Codes of block 4500–4599, prefix REST, as `CODE-BLOCKS.md` of
kariricode/exception registers them; see the table in the README,
[ADR-005](../adr/ADR-005-exceptions-and-the-rest-code-block.md) and
[ADR-006](../adr/ADR-006-one-class-per-failure.md). Each code MUST have its
own final class, built by named constructors, one per rule, with the status
and the header fields of its answer. A message names the rule and the
server's own values; it never repeats what the client sent (ExceptionsTest,
NamedConstructorsTest, CodeBlockRegistryTest).

## 9. Known limits

- **304 after rendering.** `Responder::ok()` builds the content to hash it;
  a handler that knows a version cheaply evaluates `Preconditions` first.
- **One format family.** HAL, HAL-FORMS, JSON:API and JSON; a format
  outside kariricode/hateoas is not offered, and no JSON:API extension is
  applied (ADR-009).
- **HAL for a representation without forms.** A client that asks only for
  HAL-FORMS receives HAL, not 406 (ADR-012).
- **The route is the handler's.** `JsonApiBody` does not compare a
  resource object's type or id with the endpoint; the handler answers 409
  when they differ (ADR-012).
- **PHP arrays for JSON.** A patched resource is held as associative
  arrays: an object whose member names are 0 to n-1 in order reads as an
  array, and the empty array as an object (ADR-010).
- **Any precondition is one.** `requireForUnsafe` asks for a precondition, not
  for If-Match: If-Match `*`, an If-None-Match whose tags do not match, or an
  If-Unmodified-Since when the handler gives no date, lets the change proceed
  (ADR-003).
- **Bytes, not memory.** `maxBytes` limits the bytes of the content; the
  decoded value can need up to about 90 times as much memory in `JsonBody`
  and `JsonApiBody`, and 180 times in `PatchBody`.
- **No compressed content.** A request with a content coding is refused.
- **No weak ETags written, and no tag of the handler.** `Responder` writes
  strong tags only, each the hash of the content it renders.
- **Offset pages.** `RequestPageLinks` writes the page links of
  kariricode/hateoas, by number and size.
- **No range of cursors.** `page[after]` and `page[before]` together are
  refused; cursor keys are integers, and a cursor holds no snapshot
  (ADR-013).

## 10. Conformance

SpecConformanceTest checks src/ against Specification 4.11.0: one type per
file in its namespace, tiers, `final readonly`, no static state, typed
constants, backed enums only with an outside contract (E-003), patterns
anchored with `\z`, exceptions built by named constructors on a family
base, imports where they belong, the five comment criteria, ADR and SPEC
references, and the pinned supply chain; NamedArgumentsTest checks §30 and
ProjectStructureTest §31. The quality record of a revision is
[QD-V4110-COMPLIANCE](../quality/QD-V4110-COMPLIANCE.md).
