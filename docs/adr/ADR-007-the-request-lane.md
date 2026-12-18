# ADR-007 — An Instruction Lane for the Requests of a Handler

**Status:** Accepted (2.0.0)
**Date:** 2026-12-18

## Context

KaririCode Specification 4.8.1 §13.4 (E-078) keeps the speed of a component
on the request path with instruction lanes that Valgrind counts, in the
`opcache` and `jit` modes, against a committed baseline. Every request a
REST handler serves with this package crosses it: content negotiation, the
rendering of the representation, the entity tag, the conditional request
and the JSON body. No lane measured it.

## Decision

- One lane, `rest-api-request` (`tools/quality/lane-request.php`): a pass
  serves 100 requests, built before the passes. Half read an order: an
  Accept header with three media types is negotiated, a resource with three
  links is rendered as HAL with its ETag, and one read in five revalidates
  with If-None-Match to a 304. Half update it: If-Match is checked against
  the current entity tag and a JSON body is read within its limits.
- The lane runs in the `opcache` and `jit` modes with a tolerance of 1%,
  through `composer perf-cachegrind`, against
  `tools/quality/devkit-instructions.json`.
- CI does not run Valgrind: the quality record states the counts of a local
  run on the PHP build of the baseline, and `composer perf-cachegrind`
  repeats them.

## Consequences

### Positive

- A change that slows a request by more than 1% fails the lane before it
  ships, under the JIT as under OPcache.

### Negative

- The lane counts kariricode/hateoas's rendering and kariricode/http's
  messages too: a change there moves the lane, and the record names the
  versions it was measured with.
- Under the JIT the lane counts more instructions than under OPcache
  (19,720,976 against 13,802,886 per pass on PHP 8.4.28). The lane keeps
  both modes, so a change in either shows.

## Alternatives Considered

- **A lane per part (negotiation, rendering, body).** Rejected: a request
  is what a handler pays, and the parts are short enough that per-part
  counts would drown in the lane's own loop.

## References

- KaririCode Specification 4.8.1 §13.4; erratum E-078.
- ADR-001; ADR-002; ADR-003.
