-- 008_org_membership.sql
-- Org-level membership tables. These live ABOVE tenancy: they intentionally
-- span tenants and so they have NO RLS policy and NO tenant_id column. Access
-- is gated by application logic only, mediated through src/Org/.
--
-- A separate database role (kcc_org) is created for org-level access. The
-- application MUST switch to this role (or a role that inherits it) for any
-- code path that reads org_* tables. The default tenant-scoped role (kcc_app)
-- is denied direct access; reviewers reject any kcc_app-bound code that
-- queries these tables.
--
-- Depends on 001_row_level_security.sql for kcc_app role.

BEGIN;

-- ---------------------------------------------------------------------------
-- Org-level service role
-- ---------------------------------------------------------------------------

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'kcc_org') THEN
        CREATE ROLE kcc_org NOLOGIN;
    END IF;
END
$$;

-- ---------------------------------------------------------------------------
-- Tables
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS organizations (
    id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    name        text NOT NULL,
    created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS org_tenants (
    org_id     uuid NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    tenant_id  uuid NOT NULL,
    added_at   timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (org_id, tenant_id)
);

CREATE INDEX IF NOT EXISTS idx_org_tenants_tenant ON org_tenants(tenant_id);

CREATE TABLE IF NOT EXISTS org_user_grants (
    id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    org_id      uuid NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    user_id     uuid NOT NULL,
    role        text NOT NULL CHECK (role IN ('org_viewer', 'org_admin')),
    granted_at  timestamptz NOT NULL DEFAULT now(),
    granted_by  uuid NOT NULL,
    UNIQUE (org_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_org_user_grants_user ON org_user_grants(user_id);

-- ---------------------------------------------------------------------------
-- Access control: explicit deny to tenant-scoped role; allow org role only
-- ---------------------------------------------------------------------------

REVOKE ALL ON TABLE organizations, org_tenants, org_user_grants FROM PUBLIC;
REVOKE ALL ON TABLE organizations, org_tenants, org_user_grants FROM kcc_app;

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE organizations, org_tenants, org_user_grants TO kcc_org;

-- ---------------------------------------------------------------------------
-- Defensive: assert no RLS is ever attached to these tables. RLS would create
-- a false sense of cross-tenant safety; we want explicit absence so reviewers
-- treat any read as a deliberate org-scoped action.
-- ---------------------------------------------------------------------------

ALTER TABLE organizations DISABLE ROW LEVEL SECURITY;
ALTER TABLE org_tenants DISABLE ROW LEVEL SECURITY;
ALTER TABLE org_user_grants DISABLE ROW LEVEL SECURITY;

COMMIT;
