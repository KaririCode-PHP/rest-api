# ADR-011 — Deprecation, Sunset and the API Catalog

**Status:** Accepted (2.1.0)
**Date:** 2026-12-18

## Context

A REST client learns what to do from what the server sends, not from
documents agreed out of band (Fielding 2000 §5.1.5, "hypermedia as the
engine of application state"; Fielding 2008, "REST APIs must be
hypertext-driven"). Two things a client needs fell outside what the
package wrote:

- When a resource goes away. RFC 9745 defines the `Deprecation` field, a
  Structured Field Date (`@` and the seconds since the epoch) that may be
  in the past or to come, and the `deprecation` link relation to the page
  that explains it; RFC 8594 defines `Sunset`, the HTTP date the resource
  stops answering, which MUST NOT come before the deprecation.
- Where the APIs of a host are, and how they are described. RFC 9727
  reserves `/.well-known/api-catalog` for a linkset (RFC 9264) that lists
  them with `item`, each described by `service-desc` (a machine-readable
  description, such as an OpenAPI document), `service-doc`,
  `service-meta` and `status` (RFC 8631); GET returns it as
  `application/linkset+json` with the RFC 9727 profile, and HEAD answers
  with a Link to it.

Handlers wrote these fields by hand, or did not.

## Decision

- `Integration\Http\DeprecationMiddleware`, a PSR-15 middleware for the
  routes it guards, writes `Deprecation: @<seconds>`, `Sunset` as an
  IMF-fixdate when given, and adds a Link with `rel="deprecation"` to the
  policy page when given, after any Link the handler wrote. A sunset
  before the deprecation is 4570. A failure thrown past the middleware is
  answered by the error boundary, without the fields.
- `Integration\Http\ApiCatalog`, a PSR-15 handler for GET and HEAD at
  `ApiCatalog::PATH`, takes the catalog's own URI and a map from each
  API's URI to the kariricode/hateoas `Link` objects that describe it. It
  writes the linkset once: a first entry anchored at the catalog with one
  `item` per API, then one entry per API with its links grouped by
  relation, each target with `href` and, when given, `type`, `title` and
  `hreflang` (an array, as RFC 9264 §4.2.4 asks). The answer carries
  the media type with the profile, a Link to itself with
  `rel="api-catalog"`, and a strong ETag; a client that holds it gets 304,
  and HEAD the same fields without content. `ApiCatalog::$link` is that
  Link value, for other responses, such as the API's root resource.
- A map that is not one of lists of `Link`, or a templated link, is 4570;
  an invalid URI is refused by `Link` itself.

## Consequences

### Positive

- A client finds the APIs of a host and their descriptions from the host
  name alone, and learns from any response that a resource is going away.

### Negative

- The catalog is built from the links it is given: the package does not
  read routes or OpenAPI documents. kariricode/openapi, or the
  application, serves the description `service-desc` points to.
- The middleware marks every response of the routes it guards; a
  deprecation of one representation or one parameter is the handler's to
  write.

## Alternatives Considered

- **A Deprecation method on `Responder`.** Rejected: deprecation belongs
  to routes, not to one response, and a middleware marks the 204s and the
  errors the handler writes too.
- **The catalog from the router's routes.** Rejected: a catalog lists APIs,
  not paths, and which APIs a host publishes is a decision of the
  application.

## References

- RFC 9745 §2, §3, §4; RFC 8594 §3, §6; RFC 9651 §3.3.7.
- RFC 9727 §2, §3, §4; RFC 9264 §4.2; RFC 8631 §4; RFC 6573 §2.1;
  RFC 8288 §3.
- R. T. Fielding, *Architectural Styles and the Design of Network-based
  Software Architectures*, 2000, §5.1.5; "REST APIs must be
  hypertext-driven", 2008.
- ADR-003; ADR-004.
