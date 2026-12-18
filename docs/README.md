# KaririCode\RestApi — Documentation

Where each decision about `kariricode/rest-api` 1.0.0 is written down, and how to verify it. The package follows KaririCode Specification 4.6.0 and ARFA 1.3 level 1, and builds on kariricode/http and kariricode/hateoas.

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
       ├─ Preconditions: If-Match, If-None-Match, the dates, 428          ADR-003
       │      EntityTag, EntityTags (@internal), HttpDate (@internal)
       └─ Responder(Resource | ResourceCollection)                        ADR-004
              ├─ Negotiator: Accept ─▶ MediaType                          ADR-002
              │      AcceptHeader, MediaRange (@internal)
              ├─ kariricode/hateoas: HAL, JSON:API, JSON
              └─ 200 / 201 / 304 with Content-Type, Vary, ETag, Last-Modified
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
| [SPEC-001](spec/SPEC-001-rest-api.md) | Normative behaviour: the types, negotiation, responses, content, preconditions, problem details and the known limits |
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
│   ├── Core/                Negotiator, Responder, JsonBody, Preconditions, AcceptHeader and HttpDate (@internal)
│   ├── ValueObject/         MediaType, EntityTag, MediaRange and EntityTags (@internal)
│   ├── Enum/                Format, Outcome
│   ├── Exception/           RestCode, RestException and three exceptions
│   ├── Integration/
│   │   └── Http/            RestProblemMiddleware, RequestPageLinks
│   └── Provider/            RestApiServiceProvider
├── tests/
│   ├── Unit/                each part, the exceptions, the middleware, the provider
│   └── Conformance/         Specification 4.6.0 rules over src/, §30 and §31, the code block registry
└── docs/                    ADRs, SPEC-001, the quality record
```

## Verifying

```bash
composer check                      # every gate, in CI order
kcode test --testsuite=unit         # the behaviour, rule by rule of SPEC-001
kcode test --testsuite=conformance  # Specification 4.6.0 over src/, §30, §31 and the registry
kcode docs:examples:run             # the PHP examples of the README
```
