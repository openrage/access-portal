# V1 Pipeline

`V1Pipeline` is the sole composition seam for the v1 boundary chain:

```
Ingress → Handoff (produce) → Handoff (receive) → Landing
```

It is a thin, fail-closed composition. The pipeline owns no policy: no
checks, no audit emissions, no transformation between steps, and no
try/catch. Each composed component is itself fail-closed and emits its
own tenant-local audit at its own boundary (per
`v1-foundation-scope.md` §3 and `auth-mechanisms.md` §6, §8).

`process()` is straight-line and catches nothing. Any rejection —
`IngressRejected`, `HandoffRejected`, `LandingRejected`,
`EnvelopeRejected`, `EnrollmentBindingNotFound`, or any other
component-thrown exception — propagates untouched. The boundary that
detected the failure has already audited it; the pipeline neither
duplicates, suppresses, nor supplements that audit.

The order — verify, produce, receive, coordinate — is normative: per
`multi-tenancy-foundation.md` §1, scope flows in and is re-asserted at
every receiver. Rearranging these steps would weaken that property.

Transport, HTTP entry points, and implementations of
`EnrollmentBindingStore`, `BoundaryAuditWriter`,
`HandoffIntegrityBinder`, `HandoffIntegrityVerifier`, and
`EnvelopeLander` remain deferred. They are dependencies of the
components this pipeline composes, not of the pipeline itself. The
pipeline is inert until a future step wires it behind a transport.
