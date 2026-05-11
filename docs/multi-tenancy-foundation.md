# Multi-Tenancy Foundation — Decision Spec (First Pass)

**Status:** Conceptual. First pass only. No schema, no implementation.
**Scope:** New SaaS architecture per `ARCHITECTURE_CHECKPOINT.md`. The single-tenant pilot is unaffected.

## 1. Tenant Definition and Hard Isolation Invariants

A **tenant** is a single customer governance domain: exactly one HRIS-as-identity-truth boundary (per `governance-model.md`), one access matrix, one population of identities and accounts, one set of source systems observed via a single Universal Connector Agent (per `connector-agent-charter.md`), and one operational scope for findings and audit evidence. Multiple legal properties under a common corporate parent may each be their own tenant; what makes them tenants is governance independence, not corporate structure.

**Hard isolation** here means a structural property, not a permission check: no tenant's data, configuration, runs, or evidence are reachable from another tenant's request path through any role, any internal tooling, any background worker, or any single query. The architecture must let reviewers prove isolation by inspection — the rule from `product-boundaries.md` that a single SQL statement never spans more than one tenant generalizes to every layer below.

The invariants that must hold at every layer:

- **Data.** Every persisted row belongs to exactly one tenant. No row is shared, joined, or aggregated across tenants by a single query.
- **Configuration.** Access matrices, identity-match rules, certification cadences, alert thresholds, and notification settings are tenant-scoped. No "global default" silently shapes a tenant's effective behavior without an explicit per-tenant binding.
- **Runs.** Connector ingest, normalization, reconciliation, and certification execute within a single tenant's scope per unit of work. A worker may serve many tenants over its lifetime, but never within one unit of work.
- **Logs and metrics.** Every emitted log line and metric carries tenant scope. Operational aggregation across tenants exists only as a sanctioned fan-out path, not as a back-channel.
- **Reports and alerts.** A finding produced for tenant A is delivered only into tenant A's reporting and alerting surfaces, regardless of any corporate relationship between tenants.
- **Audit evidence.** The chain from observation through normalized record, reconciliation finding, and operator action is reconstructible end-to-end within one tenant and stays within one tenant.

These invariants are conditions for the system to be considered correct. They are not features to be measured against; a violation is a defect, not a tuning opportunity.

## 2. Corporate / Org-Level View

Multi-property customers will reasonably want a roll-up across the tenants they own. The system supports this only as **fan-out over tenant-scoped queries**, never as a single cross-tenant query (per `architecture.md` and `product-boundaries.md`). The corporate viewer is conceptually an actor whose authorization grants visibility into N specific tenants; the roll-up is computed by asking each tenant in turn and aggregating in the application layer.

Allowed within this rule: authorized aggregation of per-tenant findings, KPIs, and counts computed by iterating over the tenants the viewer is entitled to see; and a corporate-scoped audit trail recording which tenant views were taken and by whom, itself partitioned so corporate-side audit cannot expose tenant content.

Explicit non-goals, in service of isolation:

- **No cross-tenant identity resolution.** A person appearing in tenant A's HRIS and tenant B's HRIS is two identities. Cross-organization people-truth is an HRIS concern, not ours (per `governance-model.md`).
- **No shared access matrix or shared entitlement catalog across tenants.** Convergence on common job codes is a customer choice expressed inside each tenant, not a platform feature.
- **No cross-tenant reconciliation.** A `ghost` or `extra` finding in tenant A is independent of any state in tenant B; reconciliation outcomes never aggregate across tenants.
- **No "super-admin" role that reads across tenants by bypassing tenant scope.** Privileged operators still act inside a tenant context; their actions are auditable inside that tenant.

The corporate view exists to inform, not to govern. Governance authority remains per-tenant.

## 3. Identity, Authentication, and Authorization Boundaries

Per `governance-model.md`, identity truth is the per-tenant HRIS. The SaaS does not maintain a cross-tenant person directory and does not authenticate end users by virtue of corporate-parent membership. Each tenant's identity population is derived from that tenant's HRIS observations and lives only within that tenant's scope.

**Authentication** establishes who the principal is — a human operator, an Agent instance, or an internal service caller. Identifying the principal is necessary but not sufficient: every authenticated session must additionally bind to a **tenant context** before any tenant data is touched.

**Tenant context** is established at the SaaS boundary from credentials the SaaS itself issued, never from a header, query parameter, body field, or Agent self-declaration. Specifically:

- For human operators, tenant context derives from the SaaS's own authorization records for that principal, not from anything the client sends.
- For Agent traffic, tenant context derives from the Agent's enrollment binding held server-side; the envelope's claimed tenant is re-verified against that binding at ingress (per `connector-agent-charter.md`).
- For service-to-service calls inside the SaaS, tenant context is propagated explicitly along the call chain and re-asserted at each internal boundary, not inferred from ambient state.

**Authorization** answers "may this principal, in this tenant, perform this action on this resource?" Tenant scope is part of the question, not a filter applied afterward. A grant in tenant A is not by that fact a grant in tenant B; cross-tenant access is a separate grant against a separate tenant.

What is **never trusted** from the client or the Agent:

- Any client-supplied tenant, organization, or corporate-parent identifier as the basis for scoping a query.
- Any Agent assertion of its own tenant identity that has not been cryptographically bound to its enrollment and verified server-side.
- Any role or privilege claim that originates outside the SaaS's own authorization store.
- Any audit metadata authored by the client or Agent without being re-stamped on the SaaS side.

Auditability-first (`architecture.md`) means every authentication, every tenant binding, and every authorization decision is recorded inside the tenant whose data was reached, in terms a compliance reviewer can read after the fact.

## 4. Conceptual Partitioning and Routing Principles

The mechanism by which tenant isolation is realized at the storage layer — row-level scoping, schema-per-tenant, database-per-tenant, or a combination — is **deferred** to a later pass. The principles below bind regardless of mechanism.

- **Tenant scope is a first-class parameter.** Every read, every write, every job, every report, and every audit entry carries an explicit tenant scope. Code that operates on tenant data without a tenant scope in hand is malformed by construction, not by convention.
- **Scope flows in, not out.** Tenant scope is established at an entry point — web request, ingress envelope, scheduled job — and propagated downward. Downstream code does not infer tenant scope from data it just read; scope is the precondition for the read.
- **Defense in depth.** Tenant scope is enforced at the application layer *and* by a database-side mechanism, so that a missing application-side predicate is caught rather than silently leaking. The specific database-side mechanism is deferred.
- **Configuration follows the same rule.** A tenant's effective configuration is resolved within its own scope. No global mutable configuration takes effect tenant-wide without an explicit per-tenant binding.
- **Connector runs are tenant-bounded units of work.** A run belongs to one tenant from the moment an envelope is accepted at ingress through normalization, reconciliation, and finding emission. Workers do not mix tenants within a unit of work even if they serve many tenants over time.
- **Telemetry is tagged at emission.** Tenant scope is attached to logs, metrics, and traces where they are produced, not joined in afterward. Cross-tenant operational dashboards are sanctioned fan-out paths with their own audit, not a privileged side door.
- **Reports and alerts are routed by tenant scope.** A finding's destination — recipients, channels, retention — is resolved against the originating tenant's configuration, never against a global default and never against another tenant's settings.
- **Audit evidence is tenant-local and tamper-evident.** The chain from observation to operator action is recorded inside the tenant with enough metadata that a compliance reviewer can trace any finding back to its source envelope without cross-tenant joins.

The choice between row-level scoping and stronger physical partitioning, along with the routing topology that supports it, is **deferred**.

## 5. Compatibility With the Connector-Agent Charter and Connector-Contract v1

This foundation assumes — and requires — the boundary properties asserted by `connector-agent-charter.md`, and forecloses any design that would relax them:

- **One Agent, one tenant.** A tenant's source observations arrive only from Agents enrolled to that tenant. There is no shared Agent fleet, no cross-tenant Agent, and no platform mode that mixes tenant traffic on a single Agent process.
- **Envelope tenant binding is contractual.** Every envelope produced under the forthcoming connector-contract-v1 is bound to exactly one tenant at the contract level. The SaaS treats tenant binding as a property of the envelope, not a hint.
- **Ingress re-verifies, every time.** The Agent's claimed tenant is checked at ingress against the SaaS-side enrollment binding. A mismatch is a hard rejection that is itself audited inside the asserted tenant; no payload from a mismatched envelope ever enters tenant scope.
- **The Agent has no governance authority.** The Agent does not assert identities, hold matrix logic, or remediate (per `connector-agent-charter.md` and `product-boundaries.md`). This foundation provides no path for the Agent to acquire such authority later, including by customer request.
- **The Agent never reaches another tenant.** Compromise of one Agent must not yield access to another tenant's data, control plane, or audit trail. Key, credential, and operational scoping must each preserve this property; the specific mechanisms are deferred.
- **Contract evolution is centrally governed.** Versioning, deprecation windows, and Agent migration are governed on the SaaS side, not negotiated per-tenant. A tenant cannot opt into a contract version that weakens isolation or auditability.

In short: this foundation depends on the Agent staying inside the boundary the charter draws, and is designed so that the Agent's non-authority is not load-bearing on Agent honesty — it is load-bearing on what the SaaS will accept.

## 6. Deferred / Open Questions

The following are deliberately not decided in this pass:

1. **Partitioning mechanism.** Row-level scoping vs. schema-per-tenant vs. database-per-tenant, and the operational trade-offs of each at expected scale.
2. **Tenant lifecycle.** Provisioning, suspending, decommissioning, and exporting a tenant; what guarantees the system makes during each transition.
3. **Authentication topology.** Identity provider model for human operators, the relationship between SaaS-side accounts and tenant-side roles, and the place of MFA and federation.
4. **Authorization model.** Whether tenant authorization is role-based, attribute-based, or relationship-based, and how corporate-viewer entitlements are expressed without becoming a back-channel.
5. **Corporate-view scope and audit.** The exact set of aggregations the org-level view is allowed to compute, and how the corporate-side audit trail is itself partitioned.
6. **Operational topology.** Per-tenant vs. shared workers, queues, and KMS keys; isolation properties of the operational plane as distinct from the data plane.
7. **Encryption boundaries.** Per-tenant key custody and rotation, and the relationship between envelope encryption at the boundary and at-rest encryption inside the SaaS.
8. **Cross-tenant view contract.** The application-layer aggregation contract that fan-out consumers must conform to, and the reviewer checklist for any new such consumer.
9. **Tenant-aware observability.** What operators may see across tenants for incident response without creating an aggregation back-channel that outlives the incident.
10. **Failure isolation.** What noisy-neighbor, partial-outage, and degradation behavior look like across tenants, and what guarantees hold when one tenant's load or failure pressures another's path.

These belong in subsequent passes. None of them justify weakening the invariants in §1 or the boundary properties in §5.
