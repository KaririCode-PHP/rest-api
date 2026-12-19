# ADR-014 — Typed cursor authorization scope

**Status:** Proposed

## Context

ADR-013 delegates scope construction to applications. Ambiguous concatenation or missing tenant identity can undermine isolation.

## Decision

Introduce an opt-in CursorScope with resource, tenant, principal, authorization context, canonical effective filter and sort. Encode ordered fields using byte-length prefixes and a version marker. Pass canonical() to the existing cursor APIs. Applications must derive identities from authenticated server context and reauthorize every request. Query canonicalization remains the responsibility of the query adapter; raw request strings are not canonical effective queries.

## Consequences

Existing string scopes remain compatible. The typed scope does not grant access or replace authorization. Changes in scope invalidate previously issued cursors. No claim of full ASVS compliance is made.

## Alternatives Considered

Delimiter concatenation is ambiguous. Automatic authorization inside a transport library would cross its responsibility boundary.

## References

- ADR-013.
- OWASP ASVS 5.0, authorization and cryptography.
