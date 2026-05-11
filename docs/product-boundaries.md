\# Product Boundaries - Quick Reference



\*\*This system is Access Governance + Control Layer\*\*  

\*\*Not\*\* a general HRIS.



\### Always Ask

"Does this directly serve access rights, reconciliation, certification, or audit evidence?"



\### Green Light Features

\- HR event → Access matrix update → Reconciliation

\- Legacy system connectors

\- Configurable governance flows

\- Certification campaigns

\- Drift reporting

\- Audit pack generation



\### Red Light Features

\- Employee evaluations / performance management

\- Time tracking / scheduling

\- Payroll

\- Discipline tracking

\- Full employee self-service



\*\*Current Decision:\*\* We will \*\*not\*\* build employee evaluations, even though a module is technically feasible. Pull summary data from HRIS if needed.



\### Multi-Tenant Boundaries

The new SaaS architecture introduces multi-tenancy. The boundaries below
are additive to the rules above; nothing is relaxed.

\#### Connectors observe only — never write back

Connectors (and the on-prem Agent that hosts them) read from source
systems and ship sanitized SDC envelopes to the SaaS. They do not
write back to AD, the HRIS, the source database, the source REST
endpoint, or any other source-of-record system. Even when a customer
asks for it, the answer is no: writeback would turn the SaaS into a
provisioning tool and dissolve the separation-of-duties principle in
the governance model.

If a customer needs automated provisioning, that lives outside this
system; the SaaS provides the evidence (drift findings, ghost-access
reports, certification outcomes) and the customer's existing IGA /
provisioning tool consumes it.

\#### Cross-tenant features require fan-out architecture; no exceptions

Any feature that aggregates across tenants — corporate dashboards,
compliance roll-ups, fleet-wide reports — is implemented as N
tenant-scoped queries with application-side aggregation, per
\[`docs/architecture/cross-tenant-view.md`](architecture/cross-tenant-view.md).

A single SQL statement never touches more than one tenant's rows.
There is no "internal admin" view that joins across tenants. There
is no role that bypasses RLS. Reviewers reject single-query
cross-tenant implementations regardless of how clean they look.

This rule does not have a customer-pressure exception. The whole
point of the architecture is that we can prove tenant isolation by
inspecting the SQL, not by trusting code review. A cross-tenant
query path defeats that proof.

\#### What multi-tenancy does not change

- HRIS-per-tenant is still the identity source of truth.
- The SaaS still owns entitlement state per tenant.
- Out-of-scope features (payroll, evaluations, T&A, discipline,
  document management) remain out of scope at every tenant.
- Connectors still observe only.

