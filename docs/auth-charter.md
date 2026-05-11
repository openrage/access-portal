# Authentication & Authorization — Charter (First Pass)

**Status:** Conceptual. First pass only. No schema, no implementation, no mechanism choices.
**Scope:** New SaaS architecture per `ARCHITECTURE_CHECKPOINT.md`. The single-tenant pilot is unaffected.

## 1. Current State

In the pilot, authentication is a single trust zone. Operators sign in against the customer's directory over LDAP; group membership in that directory maps onto a small set of portal roles; the portal holds a server-side session for the duration of the visit; every authenticated session is implicitly authorized against the only data that exists, because there is only one customer's data in the database. Service callers and background jobs act under ambient trust, since there is no boundary they could cross. The arrangement bakes in several assumptions: one identity provider, one role-mapping convention, one trust zone, one audit scope, and a single notion of "logged in" that is, for practical purposes, the same as "may see what is here." None of those assumptions survive multi-tenancy. There is no longer a single directory to defer to, no longer a single dataset whose visibility is implied by login, and no longer any setting in which "authenticated" by itself is a safe answer to "may this request reach this row."

## 2. Principal and Tenant Context

A **principal** is the identified actor behind a request — a specific human operator, a specific Agent instance, or a specific internal service caller. Identifying the principal answers *who is acting*; it does not answer *on whose data they may act*.

A **tenant context** is the bound, server-asserted scope inside which a principal is currently operating. Every request that touches tenant data carries exactly one tenant context, and that context is established before any tenant data is read or written.

The hard rule: **authentication alone is never sufficient.** A session that has identified its principal but has not bound to a verified tenant context has no path to tenant data — not through any role, not through any default, not through any fallback. Tenant context is a precondition for tenant access, not a filter applied to it. A principal with no current tenant context can perform only those actions that are themselves tenant-free (e.g., choosing which tenant to enter, where authorized to do so); the moment tenant data is in question, a tenant context must already be bound.

This rule is structural: code paths that reach tenant data without a tenant context in hand are malformed by construction, consistent with `multi-tenancy-foundation.md`.

## 3. Principal Classes

Three classes of principal must be distinguished at every authentication boundary. The mechanisms that establish each are deferred; the trust properties below are not.

- **Human operators.** A person acting through a browser or operator interface. Their identity is established by credentials the SaaS itself issued or federated under SaaS-controlled terms. Their authorization is held in the SaaS's own authorization store, not derived from any tenant-side directory's notion of group membership. Their tenant context is bound from the SaaS's authorization records for that principal, not from anything they send.
- **Agent instances.** A specific enrolled Agent acting under the connector-agent charter. Per `connector-agent-charter.md`, an Agent serves exactly one tenant and has no governance authority. Its identity is bound to its enrollment, server-side, and is cryptographically backed; its tenant context is the enrollment's tenant and is re-verified at every ingress, never accepted from the envelope as a hint. An Agent is never treated as a human operator and never inherits operator privileges.
- **Internal service callers.** A SaaS-side component invoking another SaaS-side component — a worker reading from a queue, a normalization stage handing work to reconciliation, a scheduled job entering tenant scope to do its unit of work. Their identity is the calling component, asserted by the SaaS to itself, not derived from any user or Agent on whose behalf the work was originally accepted. Their tenant context is propagated explicitly along the call chain and re-asserted at each internal boundary; it is never inferred from ambient state, queue position, or data already read.

These classes are not interchangeable. A grant to one class is not a grant to another. The existence of one class's session does not establish another class's context.

## 4. Fail-Closed Isolation

Tenant context is a server-asserted property. The system is designed so that the absence of context fails the request, not so that the presence of a claim grants it.

What is **never trusted** from a client or an Agent:

- Any client-supplied tenant, organization, or corporate-parent identifier as the basis for scoping a query.
- Any Agent assertion of its own tenant identity that has not been bound to its enrollment and verified server-side.
- Any role, scope, or privilege claim that originates outside the SaaS's own authorization store.
- Any audit metadata authored by the client or the Agent without being re-stamped on the SaaS side.
- Any "remembered" tenant from a prior request, prior session, or prior unit of work that is not re-asserted under the current principal's current authorization.

Where tenant context **originates**:

- For human operators, from the SaaS's authorization records for that principal at the moment of binding.
- For Agent traffic, from the Agent's enrollment binding held server-side, re-verified at ingress against the envelope's claimed tenant.
- For internal service calls, from the explicit tenant context handed in by the caller, which itself was established at an earlier boundary that conforms to one of the rules above.

How it **propagates**:

- Scope flows in, not out. Tenant context is established at an entry point and travels downward as a precondition; downstream code does not infer scope from the data it just read.
- Every internal boundary re-asserts. A service call, a queue handoff, a scheduled-job pickup, and a background-worker claim each re-establish tenant context against the SaaS's own records, even if the upstream caller already held it.
- A missing or ambiguous tenant context fails the request. The default is rejection, not best-effort scoping.

These rules apply at the application layer. They are reinforced by, but never substituted for, any database-side enforcement deferred to the multi-tenancy foundation.

## 5. Authorization Is Tenant-Scoped By Construction

Authorization answers "may **this principal**, **in this tenant**, perform **this action** on **this resource**?" Tenant scope is part of the question, not a filter applied afterward.

It follows that:

- **A grant in tenant A is not a grant in tenant B.** An operator role, a permission, a capability, or any other authorization artifact is held against a specific tenant. Cross-tenant access is a separate grant against a separate tenant, established by the same authorization process and recorded in the same way.
- **No role bypasses tenant scope.** There is no super-admin, no break-glass operator, no support persona, and no internal-tooling principal that reads or writes tenant data outside a bound tenant context. Privileged operators still act inside a tenant context; their elevated capabilities expand what they may do within that context, never which tenants they may reach without one.
- **No global default grants tenant capability.** A tenant's effective authorization is resolved within its own scope; no platform-wide setting silently confers a permission inside a tenant without an explicit per-tenant binding.
- **Operational access is authorization, not exemption.** Operator activity needed to investigate or recover a tenant is performed under a tenant context that is itself authorized and audited inside that tenant; it is not a side door that omits either step.
- **Authorization decisions are local to the tenant whose data is being reached.** A decision made for tenant A is recorded against tenant A's audit, regardless of where the principal originated or how their grant was provisioned.

The intent is the same one expressed in `multi-tenancy-foundation.md`: isolation is a structural property reviewers can check by inspection, not a policy enforced by careful behavior.

## 6. Corporate / Org-Level Views

Some principals are entitled to see across multiple tenants they own. This entitlement is realized only as **authorized fan-out over tenant-scoped decisions** — the same rule the data path obeys, applied to authorization itself.

- A corporate-viewer principal holds N tenant-scoped grants — one per tenant they may see — not a single cross-tenant grant.
- Each per-tenant decision is made inside that tenant's scope, against that tenant's authorization records, and recorded in that tenant's audit (and, separately, in a corporate-side audit that records which tenants were viewed and by whom).
- The aggregation that produces the corporate view is performed in the application layer over those per-tenant results. There is no authorization path that resolves a corporate-viewer claim into ambient access to many tenants' data inside a single decision.

What is foreclosed:

- **No shared-access principal** that holds authority simultaneously across tenants outside per-tenant grants.
- **No cross-tenant query path** authorized by virtue of corporate parentage, support role, or operational convenience.
- **No "view as another tenant" capability** that promotes a principal from one tenant context into another without a separately authorized binding to that other tenant.
- **No corporate-side authority over a tenant's governance.** Per `governance-model.md`, governance authority remains per-tenant; the corporate view exists to inform, never to govern.

The corporate view is a consumer of tenant-scoped authorization. It is never a substitute for it.

## 7. Auditability

Per `architecture.md`, auditability is a property of the system, not a feature added on top. For authentication and authorization, that means:

- **Every authentication event is recorded.** Successful and failed attempts, the principal class involved, and the basis on which the principal was identified or rejected.
- **Every tenant binding is recorded inside the tenant whose context was bound.** When a principal enters tenant A's scope, tenant A's audit reflects who entered, when, under what authorization, and from what session or envelope.
- **Every authorization decision is recorded inside the tenant whose data was reached.** A decision to permit or deny an action against tenant A's resources lives in tenant A's audit, regardless of where the principal originated.
- **Cross-tenant viewer activity is recorded twice.** Once inside each tenant viewed (as a tenant-local access event) and once on the corporate-side audit (as a roll-up event), with the corporate-side record itself partitioned so it cannot expose tenant content.
- **Privileged and operational access is audited under the same rules.** Elevated capabilities, support actions, and incident-response access are recorded inside the tenant whose data was reached, with the same fidelity as ordinary operator activity.
- **Audit records are tenant-local and reconstructible.** A reviewer working inside one tenant can trace any authorization decision back to the principal, the binding, and the authority on which it was made, without cross-tenant joins.

If an authentication, a tenant binding, or an authorization decision cannot be explained after the fact in terms a compliance reviewer can read, the boundary has failed even if the request itself was correctly handled.

## 8. Non-Goals

To stay inside the boundary the governance model and product boundaries draw, this charter explicitly forecloses the following:

- **No HR identity.** The SaaS does not host employee records, does not maintain a person directory, and does not authenticate end users by virtue of HRIS membership. Per `governance-model.md`, HRIS-per-tenant is the source of truth for identity; authentication here concerns operators, Agents, and internal callers — not the populations those operators govern.
- **No cross-tenant identity correlation.** A human appearing as an operator in tenant A and as an operator in tenant B is two principals, authorized separately. The system does not infer that they are the same person, does not link their grants, and does not expose any feature that depends on such a link.
- **No corporate governance authority.** Corporate-parent membership confers no implicit authority over any tenant's access matrix, certification cadence, reconciliation outcomes, or operator roster. Per `product-boundaries.md` and `multi-tenancy-foundation.md`, governance authority remains per-tenant; the corporate layer is a viewer, not a governor.
- **No customer-asserted role mapping into the SaaS.** Tenant-side directory groups, corporate-parent claims, and Agent-supplied role hints are not authorization sources. Roles inside the SaaS are held in the SaaS's own authorization store.
- **No platform-wide super-principal.** No role, persona, or operational capacity reads or writes tenant data outside a bound, authorized, audited tenant context.

These are not features deferred for a later pass. They are commitments load-bearing on the rest of the architecture.

## 9. Deferred / Open Questions

The following are deliberately not decided in this pass:

1. **Operator identity topology.** Whether human operators authenticate against SaaS-issued credentials, federated identity, or a hybrid — and how that choice interacts with tenant boundaries and corporate parentage.
2. **Multi-factor and step-up.** When a second factor is required, when re-authentication is required for sensitive actions, and how step-up interacts with an already-bound tenant context.
3. **Authorization model.** Whether per-tenant authorization is role-based, attribute-based, relationship-based, or a combination — and the form in which corporate-viewer entitlement is expressed without becoming a back-channel.
4. **Session model.** Lifetime, revocation, and concurrency rules for human-operator sessions; rules for switching tenant context within a session versus requiring a new session.
5. **Agent principal lifecycle.** Enrollment, renewal, suspension, and revocation of Agent identities, and the relationship between Agent identity and the SDC envelope's tenant binding (consistent with `connector-agent-charter.md`).
6. **Internal service identity.** How SaaS-side components identify themselves to one another, how tenant context is carried across queues and scheduled jobs, and what the failure mode looks like when a downstream consumer cannot re-assert context.
7. **Operator-on-tenant access for support and incident response.** What forms of authorized operator access into a tenant exist beyond ordinary in-tenant roles, how they are scoped in time and capability, and how they are audited inside the tenant.
8. **Corporate-viewer entitlement shape.** The exact form of an entitlement that grants visibility into N specific tenants without becoming a single grant that spans them, and the reviewer checklist for any new corporate-side capability.
9. **Authorization data isolation.** Whether the SaaS's own authorization records are themselves partitioned per tenant, shared with strict scoping, or some combination, and what the audit story is for changes to a tenant's authorization state.
10. **Failure semantics.** What "denied," "unauthenticated," "no tenant context," and "tenant unavailable" each mean to clients and to internal callers, and how those distinctions are surfaced without leaking cross-tenant information.

These belong in subsequent passes. None of them justify weakening the rules in §2, §4, §5, or §6, or relaxing the non-goals in §8.
