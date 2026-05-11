# Authentication & Authorization Mechanisms — First Pass (Conceptual)

**Status:** Conceptual. First pass only. No mechanism choices, no schema, no implementation, no library or protocol selection.
**Scope:** New SaaS architecture per `ARCHITECTURE_CHECKPOINT.md`. The single-tenant pilot is unaffected.
**Relation to other documents:** This pass elaborates `auth-charter.md` at the mechanism-property level, consistent with `multi-tenancy-foundation.md` and `connector-agent-charter.md`. It does not weaken any rule in those documents; where a question would require doing so, it is surfaced in §10 as deferred.

## 1. Current State

In the pilot, authentication, authorization, and tenant scope are not separable concerns — they are the same concern collapsed into a single trust zone. An operator's browser presents credentials that the portal binds against the customer's directory over LDAP; group membership in that directory drives the small set of portal roles the operator may exercise; the portal opens a server-side session for the visit; and from that point on, "authenticated" and "authorized to see what is here" mean the same thing, because there is exactly one customer's data in the database. There is no mechanism that distinguishes one tenant's scope from another, because there is no other tenant. Internal callers — background workers, scheduled jobs, the connector framework — run in the same process under ambient trust; they do not present an identity to the rest of the system because there is nothing to present an identity to. Audit is recorded, but it is recorded in a single shared scope, because there is only one. Connector code, governance code, and operator-session code share one codebase, one database, one process boundary, and one notion of "logged in."

The arrangement bakes in mechanism-level assumptions that do not survive multi-tenancy: that there is one identity provider whose group claims may be honored as roles; that a session, once opened, implicitly authorizes access to whatever rows exist; that internal callers need no distinct identity because they do not cross any boundary; that "tenant" is not a parameter of any decision because it has no values; that role membership and data scope can be conflated because the data is one scope; and that audit can be a single ledger because there is one customer to audit. None of these assumptions are recoverable by careful coding inside the same shape. They are mechanism assumptions, and the new architecture must replace the mechanisms, not patch the policy applied on top of them.

## 2. Tenant Context as a Mechanism Property

Tenant context, in mechanism terms, is a server-asserted, per-request value that must be present and bound to the current principal before any code path that touches tenant data is reachable. This is a property of the call shape, not of the careful behavior of the code inside it.

- **Established at an entry point, never inferred.** Tenant context is created at exactly the boundaries enumerated in §3 — operator entry, Agent ingress, internal handoff — by consulting SaaS-side records about the principal. It is never derived from a header, query parameter, body field, cookie value, envelope hint, queue payload, prior session memory, or row already read. A request that arrives with a claim of tenant scope is treated as a claim, not as scope; the SaaS resolves scope on its own terms or the request fails.
- **Bound to the current principal.** Context is not a free-floating value the request carries; it is the resolved answer to "this principal, at this moment, in this scope." A change of principal — even within a session — invalidates a prior binding. A change of scope requires re-binding under the same principal's current authorization, not promotion of an existing binding.
- **Single-valued for the unit of work.** Each request, each ingress envelope acceptance, each internal call, and each scheduled-job pickup carries exactly one tenant context for its duration. There is no mechanism by which a single unit of work straddles two tenants, consistent with `multi-tenancy-foundation.md` §1.
- **A precondition, not a filter.** The mechanism does not first compute results and then narrow them by tenant. Tenant scope enters the question being asked, not the answer being trimmed. Code paths that read tenant data without a context in hand are malformed by construction, not malformed by accident.
- **Carried explicitly, not ambiently.** Tenant context is propagated as an explicit parameter along every call that crosses a meaningful internal boundary. Thread-local, request-local, or process-global storage may be used as a transport, but the mechanism must require the context to be present at each boundary, not assume the boundary inherits it.

The absence of a tenant context where one is required is itself a mechanism event: the request is rejected at the boundary that detected the absence, with the absence recorded at that boundary, and no downstream code is given the chance to fall back to a default scope.

## 3. Establishment and Re-Assertion at Each Boundary

The three boundaries at which tenant context originates each have distinct mechanism properties. The mechanism choices are deferred; the properties below are not.

### 3.1 Operator entry

When a human operator's session reaches the SaaS, the mechanism must:

- Identify the principal as a human operator using credentials the SaaS issued or federated under SaaS-controlled terms (per `auth-charter.md` §3). Anything a tenant-side directory says about that person is a claim, not a SaaS authorization fact.
- Resolve, from the SaaS's own authorization records, the set of tenants this principal may currently enter and the conditions under which they may enter each. The set may be empty, single, or many; each entry is its own tenant-scoped grant.
- Bind exactly one tenant context for the operator's current activity by consulting that authorization, not by reading anything the operator's client supplies as a hint about which tenant they meant.
- Treat the act of binding itself as an authorization decision recorded inside the tenant being entered (per §6 and `auth-charter.md` §7).
- Treat any change of tenant context within an existing session as a fresh binding under the same principal's current authorization, not as a privilege carried forward from the prior context.

A session may exist without a tenant context; such a session can perform only tenant-free actions (e.g., choosing which tenant to enter, where authorized to do so). The moment a tenant data path is requested, a context binding must already have occurred under the rules above.

### 3.2 Agent ingress

When an envelope arrives from an enrolled Agent (per `connector-agent-charter.md` §3 and `multi-tenancy-foundation.md` §5), the mechanism must:

- Identify the Agent as an Agent principal — never as an operator, never as an internal service caller — using its server-side enrollment binding, cryptographically verified at ingress. The Agent's self-declaration of tenant in the envelope is a claim and is treated as one.
- Resolve the tenant context from the SaaS-side enrollment binding for that Agent identity, and re-verify the envelope's claimed tenant against that binding on every envelope, not once at session start.
- Reject any envelope whose claimed tenant does not match the enrollment-bound tenant, recording the rejection inside the tenant the envelope claimed and inside the tenant the Agent is actually enrolled to where these differ — without exposing one to the other.
- Treat acceptance as a tenant-binding event recorded inside the bound tenant: who authored, under what enrollment, against what contract version (per `connector-agent-charter.md` §7), and at what ingress moment.
- Never carry an Agent's tenant binding forward as a fact about a different unit of work; each envelope re-establishes context against the current enrollment state.

The Agent never escalates into operator scope and never acquires governance authority through ingress, regardless of envelope contents. No mechanism path exists by which an Agent's identity becomes anything other than an Agent identity.

### 3.3 Internal service handoff

When one SaaS-side component invokes another — across a queue, a scheduled job, a worker pickup, a stage-to-stage handoff — the mechanism must:

- Identify the calling component as an internal service caller, not as the human or Agent on whose behalf the work was originally accepted. The original principal's identity is metadata on the work item, not the identity asserting the internal call.
- Carry tenant context as an explicit, integrity-protected parameter of the handoff itself, not as ambient state the receiver is expected to inherit from queue position, message order, table partition, or data already in hand.
- Re-assert tenant context at the receiver against the SaaS's own records — that the work item's tenant still exists, is still in a state where work may proceed, and that the receiver's own scope is consistent with operating under that tenant — rather than trusting the upstream caller's prior assertion to remain valid.
- Fail the handoff at the receiver when context is missing, ambiguous, conflicting with the receiver's own scope, or referring to a tenant the receiver cannot bind to. Best-effort scoping is not an option; the default is rejection.
- Record the handoff as a tenant-local event inside the tenant whose work was picked up, with enough metadata to reconstruct which component handed off to which, under what tenant, and against which prior boundary's binding.

Internal callers therefore have an identity mechanism distinct from operators and from Agents. The shape of that mechanism is deferred; the requirement that it exists, and that it be re-asserted at every internal boundary rather than inherited, is not.

## 4. Distinguishing the Three Principal Classes

Per `auth-charter.md` §3, three principal classes — human operators, Agent instances, and internal service callers — must be distinguishable at every authentication boundary and never conflated. The mechanism properties that follow from this:

- **Distinct identity surfaces.** Each class is identified by a mechanism that is structurally separate from the others. A credential or token issued to one class is not a credential the others may present, and a verifier accepting one class's identity is not a verifier that will accept another's. The specific mechanisms — what an operator presents, what an Agent presents, what an internal caller presents — are deferred; the structural separation is not.
- **Class is determined at the verifier, not by the carrier.** The mechanism does not ask "is this a session?" generically and then infer class from context. It asks "is this a human-operator session?" or "is this an Agent envelope?" or "is this an internal-service call?" specifically. Each verifier knows the class it accepts and rejects everything else.
- **Class is part of every downstream decision.** Authorization (per §5), tenant context binding (per §3), and audit (per §6) all carry the principal class as a first-class property. A grant to one class is never silently honored as a grant to another. A session that holds a human-operator's authorization cannot carry an Agent's tenant binding; an Agent envelope cannot carry an operator's privileges; an internal-service call cannot inherit a human's elevated capabilities by virtue of having originated, much earlier, from a human-operator request.
- **No class promotion.** There is no mechanism by which an Agent acquires operator scope, an operator acquires internal-service scope, or an internal-service caller acquires either. Where an internal worker must do something on behalf of an originating human or Agent, it does so as itself, with the originating principal recorded as work-item metadata for audit purposes — not as an impersonation that the worker now wears.
- **Class-class conflation is a defect.** If a code path receives a principal whose class is not the one it expects, the mechanism fails closed at that path, regardless of whether the principal's authorization would otherwise cover the action. Conflation is not "unusual but recoverable"; it is malformed by construction.

The three classes are not three roles within one identity model. They are three identity models that must coexist without leaking into each other.

## 5. Fail-Closed Isolation as a Mechanism Property

"Fail closed" means that the mechanism rejects requests in the absence of a proven, server-asserted property — not that the mechanism grants requests in the presence of a plausible-looking claim. In mechanism terms:

- **The default is rejection.** The mechanism is built so that the path of least resistance, when something is missing, is to fail the request. Granting access requires affirmative resolution against SaaS-side records; absence of that resolution is itself the rejection.
- **Rejection happens at the earliest boundary that can detect it.** A missing or unverifiable principal identity fails at the identity boundary; a missing tenant context fails at the binding boundary; a missing authorization fails at the decision boundary. Downstream code is not given the opportunity to compensate, fall back, or "try anyway with reduced scope." Each boundary owns its rejection.
- **What is rejected is enumerable.** A request that lacks a verified principal is rejected. A principal that lacks a bound tenant context for a tenant data path is rejected. A bound context that does not match the resource being addressed is rejected. A claim from a client, an Agent, or an upstream caller that is not corroborated by SaaS-side records is rejected. None of these rejections is conditional on convenience.
- **What is never silently scoped is enumerable.** A query is never silently narrowed by tenant on behalf of an absent context. A role check is never silently relaxed because no role was found. An Agent envelope is never silently retagged to a different tenant because its claim "looked close enough." An internal handoff is never silently treated as the upstream caller's tenant because the receiver couldn't determine its own. Silence in any of these places is a defect, not a fallback.
- **Defense in depth is required, not optional.** Per `multi-tenancy-foundation.md` §4, application-layer scope is reinforced by a database-side mechanism so that a missing application-layer predicate is caught rather than leaking. The mechanism must therefore assume that application-layer code will sometimes be wrong, and the system must still fail closed when it is. The specific database-side mechanism is deferred; the requirement that one exist, and that it not be substitutable by application-layer care, is not.
- **Failures are observable without leaking.** A rejection is recorded, classified, and surfaced to the caller in terms that do not disclose cross-tenant information (per §10 deferred question on failure semantics). The mechanism does not distinguish "no such tenant" from "tenant exists but you may not enter" in a way that leaks the existence of tenants the caller has no right to know about.

Fail-closed is, in this sense, a property of the mechanism's shape, not a virtue of its operators. A reviewer should be able to look at any boundary and say what the failure mode is without consulting the policy applied above it.

## 6. Tenant-Local Authorization Decisions

Authorization, per `auth-charter.md` §5, answers "may this principal, in this tenant, perform this action on this resource?" In mechanism terms:

- **Tenant scope enters the decision call.** The decision mechanism takes principal, tenant, action, and resource as inputs that are all required. A decision call without tenant scope is not a decision call; it is a malformed invocation that fails at the boundary.
- **The decision is resolved against the bound tenant's records.** The authorization records consulted are those that pertain to the tenant whose data is being reached. A grant in tenant A is consulted only when the bound context is tenant A. Cross-tenant grants do not exist as a single artifact; they exist as N separate per-tenant grants, each consulted only inside its own tenant's scope.
- **No global override changes the answer.** No platform-wide setting, global role, or out-of-tenant principal grants tenant-scoped capability. Where a principal may legitimately exercise elevated capability inside a tenant, that elevation is a per-tenant grant, recorded against that tenant, and visible to that tenant's audit (per `auth-charter.md` §5 and `multi-tenancy-foundation.md` §1).
- **The decision is recorded inside the tenant whose data was reached.** The audit boundary for the decision is the tenant whose resource was the subject, regardless of where the principal originated, how their grant was provisioned, or which session or envelope brought them in. There is no decision whose record lives outside any tenant; there is no decision whose record lives in some other tenant.
- **The decision is reconstructible from inside that tenant.** A reviewer working inside the tenant must be able to answer, after the fact: who acted, in which class, under which tenant binding, against which authorization record, with what outcome. The reviewer must not need to perform a cross-tenant join, consult a corporate-side ledger, or correlate against a global authorization store to do so.
- **Privileged and operational decisions follow the same shape.** Support access, incident-response access, and other elevated activity are not exempt from any of the above; they take the same call shape, consult the same tenant-scoped records (with whatever per-tenant elevation grants exist), and write to the same tenant-local audit. There is no separate, lower-rigor decision path for "operational" activity.

The mechanism therefore has no notion of an authorization decision that floats above tenants. Every decision lives inside exactly one tenant's context, by construction.

## 7. Corporate / Org-Level Viewing as Fan-Out

Corporate-viewer entitlement, per `auth-charter.md` §6 and `multi-tenancy-foundation.md` §2, must be realized as authorized fan-out over per-tenant decisions, never as a single cross-tenant decision. In mechanism terms:

- **A corporate-viewer principal holds N tenant-scoped grants.** The mechanism does not represent corporate-viewer entitlement as a single grant that resolves to many tenants in one call. It represents it as N grants — one per tenant the viewer may see — each established, stored, and consulted separately.
- **Each per-tenant decision is a full §6 decision.** When a corporate viewer reaches data, the mechanism makes one tenant-local authorization decision per tenant being reached, against that tenant's authorization records, recorded in that tenant's audit. There is no shortcut decision path that authorizes "across" tenants in one resolution.
- **Aggregation lives above the decision boundary.** The roll-up that produces the corporate view is computed in the application layer over the per-tenant results that came back from the per-tenant decisions. The decision mechanism itself is unaware of the aggregation; it only ever decides one tenant at a time.
- **Two audit records, partitioned.** Per `auth-charter.md` §7, corporate-viewer activity is recorded once inside each tenant viewed (as ordinary tenant-local access) and once on a corporate-side audit (as a roll-up event that records which tenants were viewed and by whom). The corporate-side record is itself partitioned so it cannot expose tenant content; it records the act of viewing, not what was viewed.
- **No promotion path.** There is no mechanism by which a corporate-viewer principal becomes, even briefly, a principal with ambient authority across tenants. There is no "view as another tenant" capability that crosses from one bound context into another without a separately authorized binding to the destination tenant. There is no support persona, no operational override, no "flatten the org for this report" path.
- **No corporate-side governance.** Per `governance-model.md` and `auth-charter.md` §8, the corporate layer is a viewer, not a governor. The mechanism provides no decision path by which a corporate-side principal alters a tenant's access matrix, certification cadence, reconciliation outcomes, or operator roster. Where a corporate-side principal must act inside a tenant, they do so as a per-tenant operator under a per-tenant grant, audited inside that tenant.

Corporate-level viewing is, in mechanism terms, a consumer of the per-tenant authorization mechanism. It is never a substitute for it, and there is no path by which it could quietly become one.

## 8. Auditability as a Mechanism Requirement

Per `architecture.md` and `auth-charter.md` §7, auditability is a property of the system, not a feature added on top. For the auth mechanism specifically:

- **Every authentication attempt produces a record.** The mechanism records successes and failures, the principal class involved, and the basis on which the principal was identified or rejected. Failed attempts are recorded with enough metadata to reconstruct the failure without disclosing cross-tenant information.
- **Every tenant binding produces a tenant-local record.** When a principal binds to tenant A, the binding is recorded inside tenant A: who bound, in which class, under what authorization, from what session or envelope, at what moment. A binding that is rejected against tenant A is recorded inside tenant A as a rejection at the binding boundary.
- **Every authorization decision produces a tenant-local record.** The decision (§6) writes to the tenant whose data was the subject. Permits and denies are recorded with the same fidelity; a deny is not less informative than a permit.
- **Records are reconstructible from inside one tenant.** A reviewer working inside tenant A can trace any decision in tenant A back to the principal, the binding, and the authorization records consulted, without needing to query another tenant's audit or a global ledger. Cross-tenant joins are not part of the reconstruction story.
- **Audit follows the principal across handoffs without losing class.** When a unit of work passes through multiple internal handoffs, the audit chain inside the bound tenant retains the principal class at each step. An action ultimately performed by an internal service caller on behalf of a human-originated request is not recorded as a human-originated action; it is recorded as an internal-service action with the originating principal as referenced metadata.
- **The corporate-side audit is partitioned from tenant content.** The corporate-side roll-up audit records the *act* of cross-tenant viewing, not the data that was viewed. Tenant content does not leak into the corporate audit, and corporate-audit access is not a back-channel into tenant content.
- **Records resist after-the-fact re-stamping.** The mechanism is built so that audit content authored by clients, Agents, or upstream callers is treated as referenced claim, not as authoritative record. The authoritative record is what the SaaS-side boundary stamped, not what the caller said had happened.

A boundary that produces an action without a reconstructible audit record has failed even if the action itself was correctly authorized. The mechanism therefore makes recording the act of crossing the boundary, not just the boundary's outcome.

## 9. Non-Goals

To stay inside the rules drawn by `auth-charter.md` §8, `multi-tenancy-foundation.md` §2, `governance-model.md`, and `connector-agent-charter.md` §3, the mechanism explicitly forecloses:

- **No HR identity mechanism.** The auth mechanism does not host employee records, does not maintain a person directory, and does not authenticate end users by virtue of HRIS membership. HRIS-per-tenant remains the source of truth for identity (per `governance-model.md`); the auth mechanism concerns operators, Agents, and internal callers — not the populations those operators govern.
- **No cross-tenant identity correlation mechanism.** A human appearing as an operator in tenant A and as an operator in tenant B is two principals to the mechanism, authorized separately, audited separately, bound separately. The mechanism does not infer they are the same person, does not link their grants, does not expose any feature that depends on such a link, and does not provide a back-channel by which such a link could be reconstructed.
- **No customer-asserted role mapping.** Tenant-side directory groups, corporate-parent claims, and Agent-supplied role hints are not authorization sources to the mechanism. Roles inside the SaaS are held in the SaaS's own authorization store, regardless of what a customer-side identity provider asserts about the same person.
- **No platform-wide super-principal.** No role, persona, identity, or operational capacity in the mechanism reads or writes tenant data outside a bound, authorized, audited tenant context. There is no mechanism switch, configuration flag, or build mode by which such a principal could exist.
- **No cross-tenant decision path.** The mechanism does not provide an authorization call shape that resolves an action against multiple tenants in a single decision. Cross-tenant operations are realized only as fan-out over per-tenant decisions (§7); there is no single-decision shortcut.
- **No corporate-side governance authority.** Corporate-parent membership confers no implicit authority, in the mechanism, over any tenant's access matrix, certification cadence, reconciliation outcomes, or operator roster. The corporate layer is a viewer in the mechanism; it is not a governor.
- **No silent scoping.** The mechanism never narrows a query, relaxes a role check, retags an envelope, or substitutes a tenant context on behalf of a principal who failed to provide one. Where context is missing, the mechanism rejects; it does not invent.

These are not items deferred for a later pass. They are commitments load-bearing on the rest of the mechanism, and on the architecture above it.

## 10. Deferred / Open Questions

The following are deliberately not decided in this pass. They are mechanism-specific questions; their resolution must conform to §1–§9 and to the rules in `auth-charter.md`, `multi-tenancy-foundation.md`, and `connector-agent-charter.md`.

1. **Operator identity topology.** The mechanism by which a human operator's identity is established — SaaS-issued credentials, federated identity, or a hybrid — and how that mechanism interacts with tenant boundaries and corporate parentage without becoming a back-channel.
2. **Multi-factor and step-up.** The mechanism by which a second factor is required, when re-authentication is required for sensitive actions, and how a step-up event interacts with an already-bound tenant context (re-bind, refresh, no-op).
3. **Session model.** Lifetime, revocation, and concurrency rules for human-operator sessions; the mechanism by which tenant context may switch within a session versus require a new session; and how revocation propagates across in-flight units of work.
4. **Authorization model shape.** Whether per-tenant authorization is role-based, attribute-based, relationship-based, or a combination — and the call shape by which corporate-viewer entitlement is expressed as N per-tenant grants without becoming a single cross-tenant artifact.
5. **Authorization data isolation.** Whether the SaaS's own authorization records are partitioned per tenant, shared with strict scoping, or some combination, and the mechanism by which changes to a tenant's authorization state are themselves audited inside that tenant.
6. **Internal service identity.** The mechanism by which SaaS-side components identify themselves to one another, the form in which tenant context is carried across queues, schedulers, and worker pickups, and the failure mode when a downstream consumer cannot re-assert context against current SaaS records.
7. **Agent principal lifecycle.** The mechanism for enrolling, renewing, suspending, and revoking Agent identities, and the relationship between Agent identity and the SDC envelope's tenant binding (consistent with `connector-agent-charter.md` §8). How in-flight envelopes from a revoked Agent are handled at ingress is part of this question.
8. **Operator-on-tenant access for support and incident response.** What forms of authorized operator access into a tenant exist beyond ordinary in-tenant roles, the mechanism by which they are scoped in time and capability, and the audit shape inside the tenant. The non-goal that no such access bypasses tenant scope is not deferred; the shape of the access that conforms is.
9. **Corporate-viewer entitlement representation.** The exact representation of an entitlement that grants visibility into N specific tenants without becoming a single grant that spans them, and the reviewer checklist for any new corporate-side capability that consumes per-tenant decisions.
10. **Failure semantics.** The mechanism by which "denied," "unauthenticated," "no tenant context," "tenant unavailable," and "principal class not accepted at this boundary" are distinguished, surfaced to clients and to internal callers, and recorded — without leaking cross-tenant information through the distinction itself.
11. **Class verification topology.** The mechanism by which each verifier (operator, Agent, internal-service) is structurally separated from the others, deployed without overlap, and reviewed for absence of accidental acceptance of another class's credential.
12. **Defense-in-depth alignment with the partitioning mechanism.** How the application-layer fail-closed properties in §5 align with whatever database-side mechanism `multi-tenancy-foundation.md` §6 (deferred there) eventually selects, so that neither layer is load-bearing on the other's correctness.

These belong in subsequent passes. None of them justify weakening the mechanism properties in §2–§8, or relaxing the non-goals in §9.
