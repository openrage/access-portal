# v1 Adapters — Handoff Integrity

This directory holds **adapter implementations** of the `HandoffIntegrityBinder` and `HandoffIntegrityVerifier` contracts defined in `/v1/Handoff/`. Adapters realize those contracts for a concrete key-custody substrate; they do not modify the contracts.

## Current adapters

- **`HmacHandoffIntegrityBinder`** + **`HmacHandoffIntegrityVerifier`** — the first paired adapters. **Dev/test only — NOT for production key custody.** Deterministic HMAC-SHA-256 over the `(tenant, principal identity, envelope id)` tuple, with a Unit-Separator (`\x1F`) field delimiter and constant-time comparison at verification.
- **`InMemoryIntegrityKeyHolder`** — adapter-internal collaborator that holds per-tenant key material in memory. NOT a contract; consumed only by the matched binder/verifier pair above. The holder enforces per-tenant key scope by construction; no cross-tenant key exists in the holder (per `security-charter.md` §4). Fail-closed at construction on malformed or insufficient (<32-byte) key material.

## Pairing

The binder and verifier are matched **structurally** by sharing the same `InMemoryIntegrityKeyHolder` instance at construction. There is no regime-discovery, no negotiation, and no runtime identity check between the two halves.

## Deferred

Persistent and KMS-backed integrity-key custody are **deferred** and MUST NOT be added here until a Strategist step explicitly authorizes one. A KMS-backed binder/verifier pair will live alongside the in-memory pair; this pair stays as-is.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the contract's one method each — the binder exposes `bind(...)`; the verifier exposes `verify(...)`. The holder is adapter-internal and is not consulted by any other v1 component.
- be deterministic for a given tuple and per-tenant key.
- never incorporate envelope payload content into the integrity computation.
- never reach cross-tenant key material — per-tenant scope is enforced at the holder.
- never log, persist key material, or expose key material through any public surface (no fingerprint, no introspection, no rotation API).
- be void-or-throw on the verifier side. Booleans are forbidden by contract.
