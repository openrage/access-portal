# Universal Connector Agent — Charter (First Pass)

**Status:** Conceptual design. Not an implementation plan.
**Scope:** New SaaS architecture only. The pilot connector framework is unaffected.

## 1. Current State

Connectors today live inside the portal codebase and run in-process against the single-tenant database. Each connector class implements a shared interface and is invoked by a central manager that reads its configuration, executes a `run()` against a source system, and writes raw rows into pilot import tables for the reconciliation engine to consume. The arrangement bakes in several assumptions: the connector and the governance core share one codebase, one tenant, one trust zone, and one operator; source-system credentials sit alongside access-matrix data; sanitization is per-connector convention rather than contractual; and the connector is free to know about identities, the access matrix, and downstream domain objects. None of those assumptions survive multi-tenancy.

## 2. Role of the Agent

The Universal Connector Agent is a **strict boundary component**. Its only job is to stand inside a tenant's network, observe local source systems, and hand sanitized observations across the trust boundary to the SaaS in a stable, contractual form. It is the customer-side end of a one-way pipe. It is not a platform, not a framework for tenant logic, and not a place where governance decisions are made or cached. Its value is measured by how cleanly it stays inside that boundary, not by how much it can do.

## 3. Non-Authority Boundaries

The Agent must never:

- Decide or assert identity. It does not match people across systems, resolve duplicates, or claim "this account belongs to this person."
- Hold or apply governance logic — no access matrix, no joiner/mover/leaver rules, no entitlement expectations, no SoD evaluation.
- Remediate. It does not write back to AD, the HRIS, source databases, REST endpoints, or any other system of record. There is no provisioning path through the Agent, ever, including by customer request.
- Reach across tenants. An Agent instance serves exactly one tenant and has no awareness that other tenants exist. There is no "fleet" concept on the Agent side.
- Retain data beyond what is needed to hand it off. Observations are transient; the Agent is not a tenant-side cache, archive, or query surface.
- Expose source data to anyone. It is not a read API, a dashboard, a debugging console, or an extraction tool for the customer.
- Make trust decisions about the SaaS or about its own configuration. It accepts identity, scope, and policy from the SaaS; it does not negotiate them.

If an idea would require the Agent to know *why* a record matters, it belongs in the SaaS, not in the Agent.

## 4. Authority That Stays in the Portal

The SaaS portal is the exclusive owner of:

- **Identity truth per tenant** — resolving observations into identities, handling orphans, deciding what counts as a match.
- **Governance authority** — the access matrix, expected entitlements, joiner/mover/leaver flows, SoD rules, certification campaigns, drift classification.
- **Reconciliation outcomes** — every `missing` / `extra` / `ghost` / `orphan` / `ok` judgment.
- **Audit and evidence** — the durable record of what was observed, what was decided, and on whose authority.
- **Cross-tenant org views** — produced only by fan-out over tenant-scoped queries, never by the Agent and never by a single cross-tenant query.
- **Tenant policy** — what each Agent is allowed to collect, how often, and under what scope; the Agent enforces policy it is given but does not author it.

Anything that resembles a decision lives here. The Agent's job ends at handoff.

## 5. Data Contract Principles

The boundary between Agent and SaaS is a **contract**, not an integration. Its principles:

- **Standardized.** One shape for all source types. The SaaS does not learn new formats per customer or per connector; new sources conform to the contract or they are not connected.
- **Sanitized by construction.** A hard, source-agnostic denylist of dangerous material is removed before any source-specific allowlist is applied. The contract is what the SaaS can safely consume, not what the source happens to expose.
- **Encrypted end-to-end at the boundary.** Confidentiality and integrity are properties of the envelope, not of the transport alone. The SaaS can prove an envelope was authored by a specific Agent and was not altered.
- **Versioned with deliberate evolution.** The contract carries an explicit version. Compatibility windows, deprecations, and breaking changes are governed centrally so Agents and SaaS can evolve without ad-hoc coupling.
- **Tenant-scoped at the envelope.** Every payload binds to exactly one tenant, and that binding is verifiable at ingress. There is no shared, tenant-ambiguous payload.
- **Minimal and purposeful.** The contract carries only what governance needs. Convenience fields, debugging extras, and "we might want this later" data do not belong in it.

Field-level concerns — what specifically travels, how it is hashed, where keys live — are deliberately out of scope for this charter.

## 6. Tenant Isolation Principles

- One Agent instance, one tenant. There is no multi-tenant Agent build and no shared Agent process.
- Tenant identity is asserted at every layer of the handoff and re-verified on the SaaS side; the Agent is not trusted to self-declare without cryptographic backing.
- An Agent's credentials, keys, and policy are scoped so that compromise of one Agent cannot reach another tenant's data, another tenant's SaaS records, or the SaaS's cross-tenant control plane.
- Tenant isolation is preserved in the data path *and* in the operational path: logs, metrics, support tooling, and incident response must not create back-channels that aggregate across tenants outside the sanctioned fan-out pattern.

## 7. Auditability Principles

Every handoff must, in principle, be able to answer:

- **Who** authored this observation — which Agent instance, bound to which tenant, under which enrollment.
- **When** it was produced and when it was accepted.
- **What** contract version it conforms to.
- **Whether** its contents are intact — that the SaaS received exactly what the Agent sent, and that no field was added, removed, or altered in transit.
- **Why** it was accepted or rejected at ingress, in terms a compliance reviewer can read without source-system context.
- **What happened next** — the chain from observation to normalized domain record to reconciliation finding must be reconstructible after the fact.

Auditability is a property of the boundary, not a feature bolted on later. If a handoff cannot be explained end-to-end, the boundary has failed even if the data looks correct.

## 8. Open Questions (Deferred)

The following are deliberately not resolved in this pass:

1. **Enrollment and identity bootstrap.** How an Agent first proves it belongs to a tenant, and how that proof is renewed over the Agent's lifetime.
2. **Policy delivery.** How tenant-specific collection scope and cadence reach the Agent, and how policy changes take effect without trusting the Agent to self-update arbitrarily.
3. **Failure semantics at the boundary.** What "delivered," "rejected," and "lost" each mean contractually, and how the Agent and SaaS reconcile their views after an outage.
4. **Backpressure and rate.** How the SaaS signals that it cannot accept more right now, and how the Agent behaves under sustained pressure without becoming a tenant-side data store.
5. **Revocation and decommissioning.** How a compromised or retired Agent is cut off cleanly, and what the SaaS does with in-flight envelopes from it.
6. **Observability without leakage.** What the Agent is allowed to expose to the customer's own operators for local troubleshooting without becoming a read surface for source data.
7. **Contract evolution governance.** Who approves a contract version bump, what the compatibility window looks like in practice, and how Agents in the field are migrated.
8. **Time and ordering.** How the SaaS reasons about ordering of observations across Agents and across reconnects, given that the Agent is not a system of record.
9. **Operator boundaries on the SaaS side.** Which SaaS roles, if any, may inspect raw envelopes versus only normalized records, and how that access is itself audited.
10. **Disaster scenarios.** What "graceful degradation" looks like when the boundary is partially broken — Agent reachable but SaaS unavailable, or vice versa — without weakening any of the principles above.

These questions are the agenda for the next pass. None of them are answered here, and none should be answered by stretching the Agent's role beyond a boundary component.
