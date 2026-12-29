# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 2.x | yes |
| 1.x | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/rest-api/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue. Include the affected release, observed behavior, expected behavior and a minimal reproduction with synthetic data.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

Every field the package reads comes from the client, who controls it in
full: the Accept field, the preconditions and their dates, the
Content-Type and Content-Encoding, Content-Length, and the content itself.
The package reads them so that none of them costs more work than its
limits allow, none is guessed at where a wrong reading changes data, and
none returns to the client or to a log. It defends these things:

| Threat | Defence |
|---|---|
| Work without bound from a header: a huge Accept, thousands of entity tags | each field is read by its grammar within a limit: 8 KiB and 64 members for Accept, 8 KiB and 64 tags for If-Match and If-None-Match (SPEC-001 §3, §6) |
| Content that is larger than it says: a small Content-Length on a large body | the bytes read are counted against `maxBytes`, whatever the header said; a declared length beyond the limit is refused before reading (REST_4502) |
| Content nested deep enough to exhaust the parser | arrays and objects deeper than `maxDepth`, 64 by default, are refused (REST_4503) |
| A patch document that asks for far more work than its size shows | a merge patch takes time linear in its members; the operations of a JSON Patch have limits together, on the levels of a location, the bytes copied and the members built again (REST_4508) (SPEC-001 §5.1) |
| Compressed content that expands without bound | a content coding is refused, with `Accept-Encoding: identity` (REST_4505) |
| Content of another type parsed as JSON | only the media types the reader is given, and `application/*+json` unless turned off, in UTF-8 (REST_4501) |
| A lost update: a change made against a version the client no longer holds | If-Match compares strongly against the current tag; with `requireForUnsafe`, every PUT, PATCH and DELETE must carry a precondition (REST_4520, REST_4504) |
| A precondition read wrong lets a change through | a malformed If-Match or If-None-Match is refused, never disregarded (REST_4506) |
| Large integers rounded into other identifiers | integers beyond PHP's range are read as strings |
| A JSON:API document whose members break its rules: an attribute named `id`, linkage that is not resource identifiers | `JsonApiBody` reads within the limits above and passes the document to kariricode/hateoas's `JsonApiReader`, which refuses it whole (HA_4445, 400) (SPEC-001 §5.2) |
| The client's input in an error, a response or a log | messages name the rule and the server's own values (E-047); a Conflict shows its family's text through `Failure` (CWE-209) |

The caller controls both cursor parameters. The trusted handler owns the
authorization decision, the effective query, the clock and the key ring.
The sort keys are visible to the caller. Keep secrets out of them.

| Threat | Control | Residual responsibility | ASVS 5.0.0 |
|---|---|---|---|
| Reuse across tenants or grants | Typed scope and a keyed scope tag | Reauthorize every request and constrain the database query to the tenant | V8.3.1, V8.4.1 |
| Old key still trusted | Explicit bounded ring and original expiry | Remove compromised material across all workers and prevent rollback | V11.1.1, V13.3.1 |
| Corrupt or oversized cursor | 512-byte bound, signature verification and HTTP 400 | Rate-limit requests and avoid logging tokens | V2.2.1, V11.4.1 |
| Partial body accepted after a stalled read | Reject an empty read before EOF | Configure upstream deadlines for blocking reads | V2.2.1 |

Out of scope, by design:

- Authentication, authorization and rate limits: the application's
  middleware and handlers decide who may do what.
- The business rules of the content: `JsonBody` and `JsonApiBody` check
  its structure; kariricode/validator or the handler checks its values,
  and the handler checks that a JSON:API resource object is of the type
  and id of its endpoint.
- The size of the request before PHP reads it: the web server's limits
  (such as `post_max_size` and the server's body limit) apply first.
- The transport: TLS, HTTP framing and request smuggling are the web
  server's.

## ASVS 5.0 requirement map

The package declares level 1. ASVS verifies applications, so each row names
what the package does and what stays with the application. The requirement text
is summarized here; the authoritative wording is in
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.3 output encoding or escaping is used when building JSON | 1 | responses and problem details are built with `json_encode()` and `JSON_THROW_ON_ERROR`, from kariricode/hateoas's arrays | build other JSON the same way | `ResponderTest`, `RestProblemMiddlewareTest` |
| V2.2.1 input is validated against expected structures and logical limits, with allow lists | 1 | content: allow-listed media types, UTF-8, no coding, a byte limit and a depth limit, an object or an array; headers by their grammars, within limits | validate the decoded values against the business rules | `JsonBodyTest`, `JsonApiBodyTest`, `NegotiatorTest`, `PreconditionsTest` |
| V4.1.1 every response with a body has a Content-Type that matches its content | 1 | `Responder` writes the negotiated format as `Content-Type`; problem details are `application/problem+json` | keep other responses the same | `ResponderTest::theNegotiatedFormatIsWrittenWithItsHeaders`, `RestProblemMiddlewareTest` |
| V8.3.1 trusted authorization boundary | 1 | binds the supplied scope | enforce access on every page | `CursorScopeTest` |
| V11.4.1 hash selection | 1 | HMAC-SHA-256 for cursor integrity | manage independent keys | `CursorsTest` |
| V8.4.1 tenant isolation | 2 | rejects a changed tenant on both edges | enforce tenant isolation in storage | `RequestCursorTest`, `CursorScopeTest` |
| V11.1.1 key lifecycle | 2 | preserves expiry during rotation and accepts removal | operate and audit the lifecycle | `CursorKeyRingTest`, [ADR-015](docs/adr/ADR-015-cursor-key-rotation.md) |
| V13.3.1 secrets management | 2 | accepts provisioned keys | supply, store and destroy secrets in a vault | operational evidence required |

Level 2 rows document partial support only. The package declares level 1.

## Supply chain

- Runtime dependencies: `kariricode/http` (status codes, and the factory of
  the responses), `kariricode/hateoas` (links, pages, and the HAL and JSON:API
  documents), `kariricode/exception` (the bases of the exceptions) and
  `kariricode/contract` (the interfaces of the service provider), with what
  they bring (the PSR-7, PSR-15 and PSR-17 interfaces); and `ext-json`.
- `composer.lock` and `devkit.lock` are committed. `composer security`
  validates the manifest, audits the runtime lock and the toolchain lock
  (`.kcode/composer.lock`) for advisories, runs the fail-closed tests (hostile input that must end in
  a refusal; alone: `kcode test --group=fail-closed`) and requires all six
  [Devkit providers](CONTRIBUTING.md#security-and-assurance). A missing
  report blocks the gate. The CI workflow defines the review boundary for
  tool pins and policy. Release owners must verify those independently.
- `composer sbom` writes a CycloneDX document; CI keeps it as a build
  artifact.
- CI installs kcode with a verified checksum, pins every action by its full
  commit SHA, and runs the dependency review on pull requests.
- Release tags are created and signed by the maintainer (Specification 4.11.0
  §32.2).
