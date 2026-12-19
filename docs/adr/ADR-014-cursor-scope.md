# ADR-014 — Typed cursor authorization scope

**Status:** Proposed
**Date:** 2026-12-18

## Context

ADR-013 delegates scope construction to applications. Ambiguous concatenation or missing tenant identity can undermine isolation.

## Decision

Group tenant, principal and effective grants in `CursorAudience`. Pass this
audience with the resource, effective filter and ordered sort to `CursorScope`.
Only the filter may be empty. Pass the object directly to the HTTP reader,
the key ring or the single key. The representation starts with `kc-scope-v1:`
followed by the six fields in resource, tenant, principal, authorization,
filter and sort order. Each has its decimal byte length and a colon before
the original bytes. The existing string API accepts that same representation.
Reserve this prefix when choosing application string scopes.

 Applications must derive identities from authenticated server context and reauthorize every request. Query canonicalization remains the responsibility of the query adapter; raw request strings are not canonical effective queries.

## Consequences

Existing string scopes remain compatible. The typed scope does not grant access or replace authorization. Changes in scope invalidate previously issued cursors. No claim of full ASVS compliance is made.

## Alternatives Considered

Delimiter concatenation is ambiguous. Automatic authorization inside a transport library would cross its responsibility boundary.

## References

- ADR-013.
- OWASP ASVS 5.0, authorization and cryptography.
