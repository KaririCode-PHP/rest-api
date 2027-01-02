# ADR-004 — Dependencies and the Formats

**Status:** Accepted
**Date:** 2026-12-17

## Context

The parts of ADR-001 read PSR-7 requests, write PSR-7 responses, render
representations and throw coded exceptions. The ecosystem already has each
piece: kariricode/http implements PSR-7, PSR-15 and PSR-17 and names the
HTTP statuses; kariricode/hateoas models a representation and writes it as
HAL or JSON:API; kariricode/exception holds the families and the registry
of codes; kariricode/contract holds the service provider contract.
Specification §31 asks that each library be used where the package meets
it, and nowhere else.

## Decision

- The runtime requires PHP ^8.4 with ext-json, and:
  - kariricode/http ^6.0.1 or ^7.0, for `HttpFactory` (PSR-17),
    `StatusCode` and the PSR-7 and PSR-15 interfaces it brings (^5.0 until
    2.0.0);
  - kariricode/hateoas ^3.0, for `Resource`, `ResourceCollection`, the HAL
    and JSON:API renderers, `Page` and `PageLinks`;
  - kariricode/exception ^2.1.10, for the family bases, `Failure` and the
    REST block of codes (ADR-005);
  - kariricode/contract ^2.16, for `DI\ServiceProvider`.
- The formats are the cases of `Format`: HAL (`application/hal+json`),
  JSON:API 1.1 (`application/vnd.api+json`), and plain JSON
  (`application/json`), which is the HAL object for a client that asks for
  JSON. The enum is backed by these media types (ARFA 1.3 E-003).
- `Responder` and `RestProblemMiddleware` take PSR-17 factories, so
  another PSR-7 implementation writes their responses; kariricode/http's
  `HttpFactory` is the default.
- Imports stay where the package meets each library, and
  SpecConformanceTest holds them there: kariricode/hateoas in `Responder`
  and `RequestPageLinks`, kariricode/contract in the provider,
  kariricode/exception in the exceptions and the problem middleware, PSR-7
  where a request is read or a response written. Media types, entity tags
  and dates need no library.

## Consequences

- A handler gets the three formats by passing a `Resource`; the format
  rules are kariricode/hateoas's, tested there.
- kariricode/router is not a dependency: page links are built from the
  request's path and query.
- A format outside the three (XML, CSV) is a new case of `Format` and a
  renderer in kariricode/hateoas.

## Alternatives Considered

- **A PSR-7 implementation of its own.** Rejected: kariricode/http is the
  ecosystem's.
- **XML and YAML, as the 2025 design listed.** Rejected: links have no
  standard representation in them that a client would follow.
- **Requiring a container implementation.** Rejected: the provider needs
  the contract only; an application brings its container.

## References

- PSR-7, PSR-15, PSR-17: https://www.php-fig.org/psr/
- draft-kelly-json-hal-11; JSON:API 1.1: https://jsonapi.org/format/1.1/
- KaririCode Specification 4.6.0, §31; ARFA 1.3, E-003.
