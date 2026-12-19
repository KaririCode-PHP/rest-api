# ADR-015 — Bounded cursor key rotation

**Status:** Proposed

## Context

ADR-013 uses one signing key. Replacing it invalidates all existing cursors.

## Decision

CursorKeyRing issues with the active Cursors instance and verifies against at most three retired instances. Preserve the existing token format. Generate independent keys using random_bytes(32) in deployment tooling and store them in a secret manager. Remove a compromised key immediately; remove retired keys after their last token expires. Do not log keys or tokens.

## Consequences

Verification costs at most four attempts. Invalid tokens receive a generic error from the ring. Rotation is controlled by deployment configuration, not client input. No key identifiers are introduced in this compatibility-first design.

## Alternatives Considered

A key identifier permits direct lookup but changes the wire format. An unbounded ring permits excessive verification work.

## References

- ADR-013.
- ADR-014.
- RFC 2104.
