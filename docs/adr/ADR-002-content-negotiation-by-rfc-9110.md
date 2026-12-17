# ADR-002 — Content Negotiation by RFC 9110

**Status:** Accepted
**Date:** 2026-12-17

## Context

A client names the representations it accepts in the Accept header, as
media ranges with weights (RFC 9110 §12.5.1). The rules are precise: the
most specific range that matches a type gives that type its weight, a
weight of 0 means not acceptable, and a weight has at most three decimals
(§12.4.2). What the server does with a tie, and with a header it cannot
read, is left to it: §12.5.1 lets a server either answer 406 or disregard
the header. Clients do send broken headers, and a header is text an
attacker controls in full.

## Decision

- `MediaType` is a type, a subtype and parameters: type and subtype in
  lower case, parameter names in lower case, values unquoted. `parse()`
  reads a Content-Type field and returns null for one out of the grammar;
  the constructor refuses a part out of it (4570). A media type never
  holds `*`: that is a range.
- `AcceptHeader` reads the members of an Accept field into `MediaRange`
  values. A field longer than 8 KiB, with more than 64 members, or with a
  member out of the grammar is disregarded as a whole, as §12.5.1 allows,
  and the response is not negotiated: the server's first type is sent.
- A weight is read from its digits in thousandths, not through a float:
  0.001 is 1, 0.5 is 500 and 1.000 is 1000.
- `Negotiator` takes the types the server offers, in its order of
  preference. For each type, the most specific matching range gives the
  weight; of equally specific ranges, the highest. The type with the
  highest weight wins, then the one a more specific range named, then the
  one offered first. When none is acceptable, `negotiate()` returns null
  and `Responder` answers 406 with the types it has.
- Every negotiated response carries `Vary: Accept` (§12.5.5).

## Consequences

- The choice is deterministic for every header, and a broken header
  never fails a request; it gets the default representation.
- A client that asks only for what the API does not have learns what it
  has from the 406.
- The limits bound the work a header can ask for: at most 64 ranges
  matched against the few offered types.

## Alternatives Considered

- **400 for a malformed Accept.** Rejected: §12.5.1 lets the server
  disregard it, and an optional header should not fail a request.
- **Disregarding Accept when nothing matches.** Rejected: a client that
  can read only CSV would get HAL it cannot parse; 406 tells it.
- **Weights as floats, multiplied and rounded.** Rejected: the grammar
  already gives the thousandths as digits; reading them needs no
  conversion and no rounding to reason about.

## References

- RFC 9110, §5.6 (field syntax), §8.3.1 (media type), §12.1, §12.4.2,
  §12.5.1, §12.5.5: https://www.rfc-editor.org/rfc/rfc9110
