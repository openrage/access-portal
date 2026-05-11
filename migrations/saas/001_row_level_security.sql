-- 001_row_level_security.sql
-- Tenant isolation via PostgreSQL RLS for the new SaaS core.
-- Idempotent: re-running this migration is safe.
--
-- Layer 3 of the tenant isolation model (see docs/architecture/tenant-isolation.md).
-- Layers 1 and 2 (TenantContext, TenantScopedRepository) live in src/Tenancy/.
-- This layer is the last-resort backstop: even if app code forgets a tenant
-- predicate, the database refuses to return rows from another tenant.

BEGIN;

-- ---------------------------------------------------------------------------
-- Application role
-- ---------------------------------------------------------------------------
-- The application connects as kcc_app. RLS applies to this role. Superusers
-- and the table owner bypass RLS unless FORCE ROW LEVEL SECURITY is set.

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'kcc_app') THEN
        CREATE ROLE kcc_app NOLOGIN;
    END IF;
END
$$;

-- ---------------------------------------------------------------------------
-- Stub DDL for the tenant-scoped tables this migration governs.
-- These are minimal stubs sufficient to attach RLS; column expansion happens
-- in subsequent migrations. Every table carries a NOT NULL tenant_id (uuid).
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS connector_imports (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS connector_runs (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS reconciliation_results (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS agent_registrations (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS identities (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS accounts (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS entitlement_grants (
    id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id    uuid NOT NULL,
    created_at   timestamptz NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------------------
-- Session-context setter (SECURITY DEFINER).
-- The application calls SELECT set_tenant_context('<uuid>') at the start of
-- every connection-borrow / request lifecycle. The setting is local to the
-- session/transaction and is reset by the connection pool on release.
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION set_tenant_context(p_tenant_id uuid)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$
BEGIN
    IF p_tenant_id IS NULL THEN
        RAISE EXCEPTION 'set_tenant_context: tenant_id may not be NULL';
    END IF;

    PERFORM set_config('app.tenant_id', p_tenant_id::text, true);
END;
$$;

REVOKE ALL ON FUNCTION set_tenant_context(uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION set_tenant_context(uuid) TO kcc_app;

-- ---------------------------------------------------------------------------
-- Enable + force RLS on every tenant-scoped table.
-- FORCE applies RLS to the table owner as well, closing a common foot-gun.
-- ---------------------------------------------------------------------------

DO $$
DECLARE
    t text;
    tables text[] := ARRAY[
        'connector_imports',
        'connector_runs',
        'reconciliation_results',
        'agent_registrations',
        'identities',
        'accounts',
        'entitlement_grants'
    ];
BEGIN
    FOREACH t IN ARRAY tables LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
        EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
        EXECUTE format('DROP POLICY IF EXISTS tenant_isolation ON %I', t);
        EXECUTE format(
            'CREATE POLICY tenant_isolation ON %I '
            || 'USING (tenant_id = current_setting(''app.tenant_id'')::uuid) '
            || 'WITH CHECK (tenant_id = current_setting(''app.tenant_id'')::uuid)',
            t
        );
    END LOOP;
END
$$;

-- ---------------------------------------------------------------------------
-- Direct table access guard.
-- Revoke broad PUBLIC access; grant only what the application role needs.
-- All access is mediated by RLS using the session-set app.tenant_id.
-- ---------------------------------------------------------------------------

DO $$
DECLARE
    t text;
    tables text[] := ARRAY[
        'connector_imports',
        'connector_runs',
        'reconciliation_results',
        'agent_registrations',
        'identities',
        'accounts',
        'entitlement_grants'
    ];
BEGIN
    FOREACH t IN ARRAY tables LOOP
        EXECUTE format('REVOKE ALL ON TABLE %I FROM PUBLIC', t);
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE %I TO kcc_app', t);
    END LOOP;
END
$$;

COMMIT;
