# v1 Adapters — Handoff Integrity

This directory holds **adapter implementations** of the `HandoffIntegrityBinder` and `HandoffIntegrityVerifier` contracts defined in `/v1/Handoff/`. Adapters realize those contracts for a concrete key-custody substrate; they do not modify the contracts.

## Inventory

- **`HmacHandoffIntegrityBinder`** + **`HmacHandoffIntegrityVerifier`** — paired adapters. Deterministic HMAC-SHA-256 over the `(tenant, principal identity, envelope id)` tuple, with a Unit-Separator (`\x1F`) field delimiter and constant-time comparison at verification (`hash_equals`). The algorithm itself is production-grade; key custody, however, is dev/test-grade because the only key holder shipped on this branch is in-memory (see below).
- **`InMemoryIntegrityKeyHolder`** — adapter-internal collaborator holding per-tenant key material in memory. **Dev/test only — NOT for production key custody.** NOT a contract; consumed only by the matched binder/verifier pair above. Enforces per-tenant key scope by construction (per `security-charter.md` §4); no cross-tenant key exists in the holder. Fail-closed at construction on malformed or insufficient (< 32-byte) key material.

## Pairing

The binder and verifier are matched **structurally** by sharing the same `InMemoryIntegrityKeyHolder` instance at construction. There is no regime-discovery, no negotiation, and no runtime identity check between the two halves.

## Integrity discipline

The HMAC binding scheme is fixed and load-bearing:

- HMAC-SHA-256 over the tuple `(tenant_value, principal_identity, envelope_id)` joined by Unit-Separator (`\x1F`). No other field is incorporated.
- The envelope's `observation_payload` is NOT part of the binding — the integrity contract guards the envelope's identity and routing, not its payload bytes (per `connector-agent-charter.md` §3 and the contract PHPDoc).
- Verification is `void-or-throw`. Booleans are forbidden by contract; a verifier that returned `false` would defeat the boundary by inviting callers to ignore the result.
- Per-tenant key custody is enforced at the holder: a binding produced under one tenant's key does not verify against another tenant's key under the same holder (proven by `AH-V5` in the harness).

## Adapter charter

Adapters in this directory MUST:

- expose **only** the contract's one method each — the binder exposes `bind(...)`; the verifier exposes `verify(...)`. The holder is adapter-internal and is not consulted by any other v1 component.
- be deterministic for a given tuple and per-tenant key.
- never incorporate envelope payload content into the integrity computation.
- never reach cross-tenant key material — per-tenant scope is enforced at the holder.
- never log, persist key material, or expose key material through any public surface (no fingerprint, no introspection, no rotation API).
- be void-or-throw on the verifier side. Booleans are forbidden by contract.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding an adapter file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.
