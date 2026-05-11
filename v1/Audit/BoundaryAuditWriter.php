<?php

declare(strict_types=1);

namespace Throughline\V1\Audit;

/**
 * Tenant-local audit writer surface for v1 boundaries.
 *
 * Every v1 boundary (Agent authentication outcome, ingress envelope
 * acceptance and rejection, internal-handoff acceptance and rejection)
 * hands one {@see BoundaryAuditRecord} to this surface. Implementations
 * are deferred to a later step; the contract below is not.
 *
 * The surface is write-only by design. There is no read, query, list,
 * search, redact, or export method, because v1 produces no operator
 * read path against audit data — a reviewer's reconstruction story
 * lives in a later boundary, against the same per-tenant scope this
 * writer lands records in.
 */
interface BoundaryAuditWriter
{
    /**
     * Persist one tenant-local boundary audit record.
     *
     * Implementations MUST:
     *   - persist the record inside the tenant scope named by
     *     {@see BoundaryAuditRecord::$tenant}, and inside no other
     *     tenant's scope;
     *   - make the record reconstructible from inside that tenant
     *     alone, with no cross-tenant join required — per
     *     multi-tenancy-foundation.md §1, auth-mechanisms.md §6 and §8,
     *     and security-charter.md §6;
     *   - fail-closed by throwing if the record cannot be durably
     *     recorded. Callers MUST NOT silently proceed on audit
     *     failure: per security-charter.md §6, a boundary without a
     *     reconstructible audit record has failed even when the
     *     action itself was correctly authorized.
     *
     * Implementations MUST NOT:
     *   - enrich the record with content not already on it;
     *   - rewrite, re-stamp, or override fields the caller authored;
     *   - persist the record into a tenant other than
     *     {@see BoundaryAuditRecord::$tenant};
     *   - persist the record into a global, shared, or cross-tenant
     *     ledger of any kind.
     *
     * @throws \Throwable when the record cannot be durably recorded.
     *         The specific exception type is left to the implementation;
     *         callers MUST treat any thrown error as a boundary
     *         failure and propagate accordingly.
     */
    public function write(BoundaryAuditRecord $record): void;
}
