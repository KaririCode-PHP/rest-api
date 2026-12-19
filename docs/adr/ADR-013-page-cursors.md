# ADR-013 — Page Cursors, Sealed, Scoped and Dated

**Status:** Accepted (2.3.0)
**Date:** 2026-12-18

## Context

kariricode/query-filter pages with an offset within a window, and its
ADR-008 adds an opt-in keyset seek: the next page is the rows past the
sort keys of the last row shown. The query filter takes those keys typed
and trusted; it reads no token. ADR-008 leaves the cursor a client holds
to the HTTP layer (encoding it, proving the server issued it, bounding its
life, binding it to the resource, the filter, the sort and the caller) and
makes refusing tampered, expired and cross-scope cursors a gate of its
acceptance. A client can change any byte of a query parameter, keep a
cursor for days, or replay one issued for another caller or another
filter; a cursor taken at face value would let it walk a collection past
the filter it was given.

The JSON:API "Cursor Pagination" profile names the parameters:
`page[after]` for the page after a cursor, `page[before]` for the page
before it, and `page[size]`. A server may refuse both cursors together, a
range, with 400; a value that is not a valid cursor is an invalid query
parameter, 400.

## Decision

`Core\Cursors` issues and reads cursors under a key of 32 bytes or more
that only the server holds, with a lifetime from 1 second to one year
(3600 seconds by default). A cursor is two base64url texts (RFC 4648 §5)
joined by a dot: the JSON payload `{"k": keys, "x": expiry, "s": tag}` and
its seal, HMAC-SHA-256 (RFC 2104) of `"cursor\0"` and the payload under the
key. The keys are one to eight integers, the sort keys of the row the
cursor falls on; the expiry is the Unix second from which the cursor is
refused; the tag is the first 16 bytes of HMAC-SHA-256 of `"scope\0"` and
the scope under the key. The scope is a text the application writes from
everything a walk depends on: the collection, the filter, the sort and the
caller.

Reading checks, in order: the length (at most 512 characters, before
anything is decoded), the form and the seal (compared in constant time),
the shape of the payload, the scope tag, then the expiry. A failure is an
`InvalidCursorException`, REST_4509, 400, which names the parameter and
never repeats the cursor (E-047): `notIssued()` for a cursor the API did
not issue or that was changed, `ofAnotherScope()` and `expired()`. The
time is passed in: the class has no clock and no side effect.

`Integration\Http\RequestCursor` reads `page[after]` or `page[before]` from
a PSR-7 request. Neither is the first page; both is a range, refused with
`rangeNotSupported()`. It gives the query without the two parameters to
the reader of the filter, the sort and `page[size]`, and writes the href of
a `next` link (`page[after]` with the cursor of the last row) and of a
`prev` link (`page[before]` with the cursor of the first row) on the path
and query of the request.

## Consequences

- A changed, expired or foreign cursor is refused before a store runs a
  query. `RequestCursorTest` checks it through `RestProblemMiddleware`,
  which answers problem details with REST_4509: the HTTP gate of
  kariricode/query-filter ADR-008.
- The keys are readable: they are the sort keys of a row the client was
  sent. The scope is not: the tag is keyed. A cursor carries nothing
  secret, so it is sealed, not encrypted.
- With a single key, replacing it or changing the scope ends the walk. The
  client starts again from the first page. ADR-015 adds a rotation window.
- No snapshot: a cursor remembers keys, not a state of the collection
  (kariricode/query-filter ADR-008).
- The problem `type` stays `about:blank`, as for every failure of the
  package; the detail of REST_4509 tells a range from a bad cursor, not the
  profile's `range-pagination-not-supported` type.
- A cursor of eight keys stays under 512 characters; a longer text is
  refused unread.

## Alternatives Considered

Encrypting the payload (AES-GCM, or libsodium's secretbox) hides keys the
client was already sent, and needs a nonce and an extension the package
does not otherwise use. A signed JWT carries a header that names its own
algorithm, the source of the weak-signature failures RFC 8725 warns of,
and fields a walk does not read. A server-side store of cursors gives
revocation at the cost of state on every page. Keys in plain text, not
sealed, let a client seek anywhere under any filter.

## References

- JSON:API "Cursor Pagination" profile
  (https://jsonapi.org/profiles/ethanresnick/cursor-pagination/).
- RFC 2104 (HMAC); FIPS 180-4 (SHA-256); RFC 4648 §5 (base64url);
  RFC 8725 §2.1, §3.1.
- RFC 9457 §3.
- kariricode/query-filter ADR-008 and SPEC-001 §4.1.
- ADR-005; ADR-006.
