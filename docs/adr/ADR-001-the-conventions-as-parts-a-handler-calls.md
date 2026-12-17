# ADR-001 — The Conventions as Parts a Handler Calls

**Status:** Accepted
**Date:** 2026-12-17

## Context

kariricode/http gives an application PSR-7 messages, PSR-15 middleware and
RFC 9457 problem details; kariricode/hateoas gives it representations with
their links, written as HAL or JSON:API. Between the two, every REST API
repeats the same conventions of RFC 9110: choosing the representation the
client accepts, marking it with validators, answering a conditional request
with 304 or 412, reading the content of a request within limits, and
answering each of these mistakes with its own status.

The first design of this package, drafted in 2025, was an orchestrator:
resources discovered from entity attributes, CRUD routes generated for
them, bulk endpoints, GraphQL and the OpenAPI document, all from one call.
That design decides the routes, the persistence and the authorization of
the application, and needs most of the ecosystem to run.

## Decision

- The package provides the conventions as parts a handler calls, and
  nothing that decides what the API is: `Negotiator` and `Responder`
  (RFC 9110 §12), `Preconditions` and `EntityTag` (§8.8, §13),
  `JsonBody` (§8.3, §8.4 and RFC 8259), `RestProblemMiddleware` for the
  statuses those parts answer, and `RequestPageLinks` for the links of a
  page.
- A handler stays a PSR-15 handler: it reads the request with `JsonBody`,
  guards a change with `Preconditions::assert()`, and returns the response
  `Responder` writes. Routing, persistence, authorization and validation of
  the business rules stay with the application and its libraries.
- Every part is a `final readonly` value that holds its settings only (ARFA
  1.3 P1); the same instance serves every request.
- `RestApiServiceProvider` binds one setup of the parts into a
  kariricode/contract container, so every handler shares it.

## Consequences

- Any router and any persistence work with the package; a handler shows
  what it does with the request.
- The parts are small enough to be checked rule by rule against RFC 9110,
  RFC 6585 and RFC 9457 (SPEC-001).
- An application writes its routes and handlers itself; the package does
  not generate endpoints.

## Alternatives Considered

- **An orchestrator that generates endpoints from entities.** Rejected: it
  decides routing, persistence and authorization for the application, and
  its behaviour hides behind attributes.
- **A middleware that renders whatever a handler returns.** Rejected: a
  PSR-15 handler returns a response; a middleware that turns a
  `Resource` into one needs handlers outside the contract.
- **Base controller classes.** Rejected: inheritance for behaviour
  (Specification §18), and a controller per framework.

## References

- RFC 9110, HTTP Semantics: https://www.rfc-editor.org/rfc/rfc9110
- PSR-15, HTTP Server Request Handlers: https://www.php-fig.org/psr/psr-15/
- KaririCode Specification 4.6.0, §18 and §31; ARFA 1.3, P1.
