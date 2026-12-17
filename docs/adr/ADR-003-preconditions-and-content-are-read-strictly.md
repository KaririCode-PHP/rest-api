# ADR-003 — Preconditions and Content Are Read Strictly

**Status:** Accepted
**Date:** 2026-12-17

## Context

Two clients that read a resource and then change it will overwrite each
other unless each change says which version it was made against: the
lost update that If-Match prevents (RFC 9110 §13.1.1). A reader that
guesses at a malformed If-Match can let such a change through. The
content of a request is the other input a handler trusts: its media type,
its coding, its size and its depth decide what the JSON parser does, and
Content-Length is only what the client says.

The Accept header is read leniently (ADR-002) because a wrong reading only
changes the format of an answer. A precondition or a content read wrong
changes data.

## Decision

- `EntityTag` holds an opaque tag of the characters RFC 9110 §8.8.3
  allows and whether it is weak; `ofContent()` gives a strong tag, the
  SHA-256 of the content in base64url. Strong comparison needs two strong
  tags; weak comparison ignores weakness (§8.8.3.2).
- An If-Match or If-None-Match field is `*` or a list of entity tags, at
  most 64 in 8 KiB; anything else is refused with 400 (4506), never
  disregarded.
- `Preconditions` evaluates the fields in the order of §13.2.2: If-Match
  (strong), else If-Unmodified-Since; then If-None-Match (weak), else
  If-Modified-Since for GET and HEAD. Dates are read in the three formats
  of §5.6.7 and compared to the second; a date that does not parse is
  ignored, as §13.1.3 and §13.1.4 ask. A method compares as sent, since
  methods are case-sensitive (§9.1).
- With `requireForUnsafe`, a PUT, PATCH or DELETE without a precondition
  is answered 428 (RFC 6585 §3). `assert()` is the guard a handler calls
  before it changes the resource: it throws 412 or 428.
- `Responder::ok()` gives every response a strong ETag of the content it
  writes, and for a GET or a HEAD evaluates the preconditions against it:
  304 with the ETag and Vary the client would have had, or 412.
- `JsonBody` reads content only of the media types it is given (by default
  `application/json` and any `application/*+json`, RFC 6839 §3.1), in
  UTF-8, without a content coding (415, with `Accept-Encoding: identity`
  for a coding). It refuses a declared Content-Length beyond `maxBytes`
  before reading, and content beyond it while reading, whatever the
  header said (413). It decodes an object or an array no deeper than
  `maxDepth`, counting the root, with integers beyond PHP's range as
  strings (400 otherwise).

## Consequences

- With `requireForUnsafe`, no client can change a resource without
  saying which version it holds, and no change overwrites one it has not
  seen.
- A 304 still costs the rendering: the ETag is the hash of the content.
  A handler that knows the version of a resource cheaply evaluates
  `Preconditions` with that tag before it builds the representation.
- Compressed request content is refused; a client sends it plain.

## Alternatives Considered

- **Weak tags by default.** Rejected: If-Match compares strongly, so a weak
  tag could never guard a change.
- **Disregarding a malformed If-Match.** Rejected: the change would go
  through unguarded.
- **Decoding gzip or deflate content.** Rejected: a small body can expand
  without bound; the limit would apply to the wrong bytes.
- **Trusting Content-Length.** Rejected: the header is the client's word;
  the bytes read are counted.

## References

- RFC 9110, §5.6.7, §8.3, §8.4, §8.8.3, §9.1, §13.1, §13.2.2, §15.5:
  https://www.rfc-editor.org/rfc/rfc9110
- RFC 6585, §3 (428 Precondition Required): https://www.rfc-editor.org/rfc/rfc6585
- RFC 8259, §8.1 and §9: https://www.rfc-editor.org/rfc/rfc8259
- RFC 6839, §3.1 (`+json`): https://www.rfc-editor.org/rfc/rfc6839
