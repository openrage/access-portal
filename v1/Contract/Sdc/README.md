# SDC v1 Envelope Contract

This directory defines the **SDC v1 envelope** — the single shape that crosses
the SaaS ↔ Agent boundary in v1.

Scope of this directory:

- Pure data contract and construction-time validation only.
- Fail-closed at construction: any missing, empty, wrong-typed, or
  unsupported field raises `EnvelopeRejected` with a short reason code.
- The `tenantClaim` field is a **claim** carried by the envelope. It is
  never authority. Scope is resolved at ingress against the SaaS-side
  enrollment binding and re-verified per envelope, in a later step.
- The companion contract the ingress will consult to resolve that scope is `EnrollmentBinding`, in `/v1/contract/enrollment/`.
- The `principalClass` field accepts only the literal Agent class value.
- The `contractVersion` field accepts only the SDC v1 literal.

This directory must remain free of:

- Transport, serialization, or wire-format logic.
- Storage, persistence, or repository code.
- Authentication, authorization, or session logic.
- Audit, logging, metrics, or tracing.
- Cryptographic operations (signing, encryption, key handling).
- Any reference to pilot code under `src/`, `modules/`, `core/`, etc.

Nothing in this directory is wired, autoloaded, or invoked yet. The
classes are inert by design until the ingress boundary is added in a
later step.
