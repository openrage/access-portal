<?php

declare(strict_types=1);

namespace Throughline\V1\Landing;

/**
 * Tenant-scoped landing surface for accepted v1 envelopes.
 *
 * The implementation persists one {@see LandingRequest}'s envelope
 * inside exactly one tenant's scope and returns one
 * {@see LandedReceipt} describing that landing.
 *
 * The lander is a WRITE-ONLY landing surface. There is no read,
 * query, list, search, update, delete, export, or batch method, and
 * there is no writeback path of any kind — per product-boundaries.md
 * and connector-agent-charter.md §3.
 *
 * Implementations are deferred to a later step. Nothing in v1 wires,
 * registers, autoloads, or invokes this interface yet.
 */
interface EnvelopeLander
{
    /**
     * Land one accepted envelope inside exactly one tenant's scope.
     *
     * Implementations MUST:
     *   - persist the envelope INSIDE the scope of $request->tenant
     *     and NOWHERE ELSE; tenant scope is a first-class parameter
     *     at write, never inferred from envelope content
     *     (multi-tenancy-foundation.md §1 and §4; auth-mechanisms.md
     *     §3 and §3.3);
     *   - fail-closed by throwing {@see LandingRejected} on any
     *     storage failure, any tenant-scope ambiguity, any
     *     cross-tenant resolution, or any attempt to land into a
     *     scope other than $request->tenant. No partial writes, no
     *     fallback tenant, no default scope (auth-mechanisms.md §5;
     *     security-charter.md §5);
     *   - return a {@see LandedReceipt} whose tenant equals
     *     $request->tenant and that describes ONLY $request->tenant —
     *     never any other tenant's content
     *     (multi-tenancy-foundation.md §1;
     *     v1-foundation-scope.md §3 "no cross-tenant query path").
     *
     * Implementations MUST NOT:
     *   - normalize, parse, transform, reconcile, deduplicate,
     *     resolve identity, or interpret the observation payload —
     *     the landed content is the envelope as received
     *     (connector-agent-charter.md §3; v1-foundation-scope.md §2
     *     deferrals — no governance, no identity resolution, no
     *     normalization);
     *   - expose, return, or surface any other tenant's content
     *     through the receipt, through a side channel, or through
     *     exception state — receipts and rejections are both
     *     tenant-local by construction;
     *   - write back to any source system, AD, HRIS, REST endpoint,
     *     file system, or database of record by any path the
     *     landing surface might reach (product-boundaries.md;
     *     governance-model.md; connector-agent-charter.md §3);
     *   - silently scope, retag, fan out across tenants, or accept a
     *     request whose tenant is the no-tenant sentinel — that case
     *     is foreclosed at {@see LandingRequest} construction and
     *     MUST remain foreclosed at the implementation.
     *
     * @throws LandingRejected when any of the above is violated.
     */
    public function land(LandingRequest $request): LandedReceipt;
}
