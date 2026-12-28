# KaririCode\RestApi — Documentation

Where each decision about `kariricode/rest-api` is written down, and how to verify it. The package follows KaririCode Specification 4.11.0 and ARFA 1.3 level 1, and builds on kariricode/http and kariricode/hateoas.

## Architecture

```text
   request (PSR-7, kariricode/http)
       │
       ▼
   RestProblemMiddleware: a RestException with a client status        ADR-005
       │                  ─▶ problem details, its exact status
       ▼
   handler
       ├─ JsonBody: media type, charset, coding, bytes read, depth       ADR-003
       ├─ JsonApiBody: a JSON:API document ─▶ Resource                   ADR-012
       ├─ PatchBody: JSON Merge Patch, JSON Patch                         ADR-010
       ├─ Preconditions: If-Match, If-None-Match, the dates, 428          ADR-003
       │      EntityTag, EntityTags (@internal), HttpDate (@internal)
       └─ Responder(Resource | ResourceCollection)                        ADR-004
              ├─ Negotiator: Accept ─▶ MediaType                          ADR-002
              │      AcceptHeader, MediaRange (@internal)
              ├─ kariricode/hateoas: HAL, HAL-FORMS, JSON:API, JSON       ADR-012
              └─ 200 / 201 / 202 / 204 / 304 with Content-Type, Vary,     ADR-008
                 ETag, Last-Modified, Cache-Control
   DeprecationMiddleware, ApiCatalog: Deprecation, Sunset, the catalog  ADR-011
   errors → RestException: a final class per code, status, headers   ADR-005, 006
```

## Documents

| Document | Question it answers |
|---|---|
| [ADR-001](adr/ADR-001-the-conventions-as-parts-a-handler-calls.md) | Why the package is parts a handler calls, not a framework that generates endpoints |
| [ADR-002](adr/ADR-002-content-negotiation-by-rfc-9110.md) | How the Accept header is read and a representation chosen |
| [ADR-003](adr/ADR-003-preconditions-and-content-are-read-strictly.md) | Why preconditions and content are read strictly, and how |
| [ADR-004](adr/ADR-004-dependencies-and-the-formats.md) | What the runtime needs, where each library is used, and which formats are written |
| [ADR-005](adr/ADR-005-exceptions-and-the-rest-code-block.md) | Which family each exception belongs to, how its status travels, and how the REST block is laid out |
| [ADR-006](adr/ADR-006-one-class-per-failure.md) | Why each code has its own final class, with one named constructor per rule |
| [ADR-007](adr/ADR-007-the-request-lane.md) | How the instructions of a handler's requests are kept |
| [ADR-008](adr/ADR-008-cache-policy-and-the-other-successes.md) | How a response is labelled for caches, and when it is 202 or 204 |
| [ADR-009](adr/ADR-009-json-api-media-type-parameters.md) | How JSON:API's `ext` and `profile` are read, in Accept and in Content-Type |
| [ADR-010](adr/ADR-010-patch-documents.md) | How a PATCH is read and applied, and with which statuses |
| [ADR-011](adr/ADR-011-deprecation-and-the-api-catalog.md) | How a deprecation is announced, and how a client finds the APIs of a host |
| [ADR-012](adr/ADR-012-hal-forms-and-json-api-request-documents.md) | How a representation tells the client how to send a change, and how a JSON:API document is read |
| [ADR-013](adr/ADR-013-page-cursors.md) | How a page cursor is sealed, scoped and dated, and what refusing one answers |
| [ADR-014](adr/ADR-014-cursor-scope.md) | How a walk stays with an authorized caller and effective query |
| [ADR-015](adr/ADR-015-cursor-key-rotation.md) | How signing keys rotate and leave service |
| [SPEC-001](spec/SPEC-001-rest-api.md) | Normative behaviour: the types, negotiation, responses, content, preconditions, problem details and the known limits |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 2.4.0 against Specification 4.11.0 |
| [QD-V480](quality/QD-V480-COMPLIANCE.md) | Specification 4.8.1 gate evidence, with its status |
| [QD-V460](quality/QD-V460-COMPLIANCE.md) | Specification 4.6.0 gate evidence, with its status |
| [SECURITY](../SECURITY.md) | How to report a vulnerability; the threat model and the ASVS map |

## ARFA 1.3 — declared level 1

| Principle | Status | Evidence |
|---|---|---|
| P1 Immutable State | met | every class but the exceptions is `final readonly`; the parts hold their settings only and serve every request, as SpecConformanceTest checks |
| P2 Reactive Flow | level 2 | not in this package: a handler returns the response the parts write |
| P3 Adaptive Context | level 2 | not in this package |
| P4 Protocol Agnosticism | met | the package is HTTP by design: it names the HTTP conventions the representations of kariricode/hateoas travel with, and stays out of the domain |
| P5 Continuous Observability | not applicable | recommended at level 1; the package exports no telemetry |

## Layout

```text
kariricode-rest-api/
├── src/                     the roles of Specification §31
│   ├── Core/                Negotiator, Responder, JsonBody, JsonApiBody, PatchBody, Preconditions, Cursors, CursorKeyRing; AcceptHeader, HttpDate, Content and JsonPatch (@internal)
│   ├── ValueObject/         MediaType, EntityTag, CachePolicy, Cursor, CursorAudience, CursorScope; MediaRange and EntityTags (@internal)
│   ├── Enum/                Format, PatchFormat, Outcome, CursorEdge
│   ├── Exception/           RestCode, RestException, RequestRejectedException and thirteen final exceptions
│   ├── Integration/
│   │   └── Http/            RestProblemMiddleware, RequestPageLinks, RequestCursor, DeprecationMiddleware, ApiCatalog
│   └── Provider/            RestApiServiceProvider
├── tests/
│   ├── Unit/                each part, the exceptions, the middleware, the provider
│   └── Conformance/         the Specification rules over src/, §30 and §31, the code block registry
└── docs/                    ADRs, SPEC-001, the quality record
```

## Verifying

```bash
composer check                      # every gate, in CI order
kcode test --testsuite=unit         # the behaviour, rule by rule of SPEC-001
kcode test --testsuite=conformance  # the Specification over src/, §30, §31 and the registry
kcode docs:examples:run             # the PHP examples of the README and docs/
```
