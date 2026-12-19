# ADR-015 — Bounded cursor key rotation

**Status:** Proposed
**Date:** 2026-12-18

## Context

ADR-013 uses one signing key. Replacing it invalidates all existing cursors.

## Decision

`CursorKeyRing` issues with the active `Cursors` instance and verifies
against it and up to three retired instances. Keep the ADR-013 wire format.

1. Provision independent keys with `random_bytes(32)` in deployment tooling.
   Store them in a secret manager. Keep keys and cursors out of logs.
2. For a planned rollover, distribute the new verification key to all readers
   before activating it. Keep the old key for verification through the last
   expiry of tokens it issued. Its configured lifetime cannot extend a token.
3. Remove a compromised key from every slot on every replica immediately.
   Reload long-running workers and confirm old cursors are refused. Anyone
   retaining the key could issue new tokens while a reader still trusts it.

## Consequences

Verification costs at most four attempts. Invalid tokens receive a generic error from the ring. Rotation is controlled by deployment configuration, not client input. No key identifiers are introduced in this compatibility-first design.

## Alternatives Considered

A key identifier permits direct lookup but changes the wire format. An unbounded ring permits excessive verification work.

## References

- ADR-013.
- ADR-014.
- RFC 2104.
