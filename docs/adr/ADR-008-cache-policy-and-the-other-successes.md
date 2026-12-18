# ADR-008 — A Cache Policy on Each Response, and 202 and 204

**Status:** Accepted (2.1.0)
**Date:** 2026-12-18

## Context

The cache constraint of REST asks that the data in a response be labelled,
implicitly or explicitly, as cacheable or not (Fielding 2000 §5.1.4).
`Responder` wrote `ETag`, `Vary` and `Last-Modified` but never
`Cache-Control`, so the only label was implicit: with `Last-Modified` and
no explicit freshness, a cache may compute a freshness of its own (RFC 9111
§4.2.2), which the API did not choose. RFC 9110 §15.4.5 also asks a 304 to
carry the `Cache-Control` the 200 would have carried, so the policy has to
reach both.

The successes a handler writes stopped at 200 and 201. Work that goes on
after the response (a report, an import) answers 202 with the status of the
work and a way to follow it (RFC 9110 §15.3.3); a change with nothing to
return answers 204 (§15.3.5). Handlers wrote both by hand.

## Decision

- `ValueObject\CachePolicy` names the three policies an API needs, as the
  `Cache-Control` field it writes (RFC 9111 §5.2.2): `noStore()`,
  `revalidate(private)` (`no-cache`: stored, validated before each use)
  and `fresh(seconds, private)` (`max-age`). `private` keeps the response
  out of shared caches. Seconds go from 0 to 2^31, the largest delta a
  cache must represent (§1.2.2); outside that, 4570.
- `ok()` and `created()` take an optional policy. `ok()` writes it on the
  200 and on the 304, which keeps ETag and Vary and gains Cache-Control and
  nothing else. Without a policy nothing changes, so 2.0 callers keep
  their responses.
- `accepted($request, $status, $monitor, $retryAfter)` answers 202: the
  negotiated representation of the status, with its ETag and Vary; the
  monitor as `Location`, the usual place, and as `Content-Location`, which
  RFC 9110 §8.7 defines for content that represents another resource; and
  `Retry-After` in seconds when the handler knows when to ask again. A
  negative delay is 4570.
- `noContent($tag)` answers 204 without content, with the ETag of the new
  representation when the handler knows it.

## Consequences

### Positive

- An API labels every response it writes, and a 304 never loses the label.
- Asynchronous work and changes without content are written the same way
  across handlers.

### Negative

- The policy is per call: a handler that wants one policy everywhere passes
  it each time. A default on the constructor would hide which responses
  carry it.
- `Location` on a 202 is a convention, not an RFC 9110 rule; the monitor
  is also in `Content-Location`, which is.

## Alternatives Considered

- **A `Cache-Control` string.** Rejected: directives combine in ways that
  contradict (`no-store, max-age=60`), and a typo is silent. Three named
  policies cover the API cases; others stay possible by setting the header
  on the response.
- **A default `no-cache` on every response.** Rejected for 2.1: it changes
  the responses of 2.0 callers in a minor release. The README recommends
  choosing a policy.

## References

- R. T. Fielding, *Architectural Styles and the Design of Network-based
  Software Architectures*, 2000, §5.1.4.
- RFC 9111 §1.2.2, §4.2.2, §5.2.2; RFC 9110 §8.7, §10.2.3, §15.3.3,
  §15.3.5, §15.4.5.
- ADR-002; ADR-003.
