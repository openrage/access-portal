-- 006_tenant_settings.sql
-- Per-tenant configuration that the SaaS reads at runtime: identity match
-- rules, reconciliation thresholds, and (future) feature flags.
--
-- Depends on 001_row_level_security.sql.

BEGIN;

CREATE TABLE IF NOT EXISTS tenant_settings (
    tenant_id                  uuid PRIMARY KEY,
    identity_match_rules       jsonb NOT NULL DEFAULT '{}'::jsonb,
    reconciliation_thresholds  jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at                 timestamptz NOT NULL DEFAULT now(),
    updated_at                 timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_tenant_settings_updated_at
    ON tenant_settings(updated_at);

ALTER TABLE tenant_settings ENABLE ROW LEVEL SECURITY;
ALTER TABLE tenant_settings FORCE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS tenant_isolation ON tenant_settings;
CREATE POLICY tenant_isolation ON tenant_settings
    USING (tenant_id = current_setting('app.tenant_id')::uuid)
    WITH CHECK (tenant_id = current_setting('app.tenant_id')::uuid);

REVOKE ALL ON TABLE tenant_settings FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE ON TABLE tenant_settings TO kcc_app;

-- ---------------------------------------------------------------------------
-- Default-row insertion on tenant creation
--
-- TODO(phase-6 tenant-lifecycle): once the canonical `tenants` table lands,
-- attach a trigger that inserts a tenant_settings row on tenant creation:
--
--   CREATE OR REPLACE FUNCTION tenant_settings_seed() RETURNS trigger AS $$
--   BEGIN
--       INSERT INTO tenant_settings (tenant_id) VALUES (NEW.id)
--       ON CONFLICT DO NOTHING;
--       RETURN NEW;
--   END;
--   $$ LANGUAGE plpgsql SECURITY DEFINER;
--
--   CREATE TRIGGER tenant_settings_seed_on_insert
--       AFTER INSERT ON tenants
--       FOR EACH ROW EXECUTE FUNCTION tenant_settings_seed();
--
-- For now, the application creates the row lazily via
-- IdentityMatchRulesRepository::updateRules().
-- ---------------------------------------------------------------------------

COMMIT;
