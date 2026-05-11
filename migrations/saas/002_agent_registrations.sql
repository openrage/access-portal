-- 002_agent_registrations.sql
-- Promotes the Phase 2 stub of agent_registrations to its production shape.
-- Depends on 001_row_level_security.sql (RLS already enabled on this table).

BEGIN;

-- ---------------------------------------------------------------------------
-- Columns
-- ---------------------------------------------------------------------------

ALTER TABLE agent_registrations
    ADD COLUMN IF NOT EXISTS agent_id          text,
    ADD COLUMN IF NOT EXISTS cert_fingerprint  text,
    ADD COLUMN IF NOT EXISTS wrapped_data_key  bytea,
    ADD COLUMN IF NOT EXISTS kms_key_id        text,
    ADD COLUMN IF NOT EXISTS status            text,
    ADD COLUMN IF NOT EXISTS enrolled_at       timestamptz,
    ADD COLUMN IF NOT EXISTS last_seen_at      timestamptz,
    ADD COLUMN IF NOT EXISTS revoked_at        timestamptz,
    ADD COLUMN IF NOT EXISTS revoked_reason    text;

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'agent_registrations' AND column_name = 'agent_id'
    ) THEN
        EXECUTE 'ALTER TABLE agent_registrations ALTER COLUMN agent_id SET NOT NULL';
        EXECUTE 'ALTER TABLE agent_registrations ALTER COLUMN cert_fingerprint SET NOT NULL';
    END IF;
EXCEPTION WHEN others THEN
    RAISE NOTICE 'agent_registrations: NOT NULL backfill skipped (existing rows present without values).';
END
$$;

-- ---------------------------------------------------------------------------
-- Constraints
-- ---------------------------------------------------------------------------

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conname = 'agent_registrations_status_check'
    ) THEN
        ALTER TABLE agent_registrations
            ADD CONSTRAINT agent_registrations_status_check
            CHECK (status IN ('pending', 'active', 'revoked', 'expired'));
    END IF;
END
$$;

CREATE UNIQUE INDEX IF NOT EXISTS idx_agent_reg_cert_fingerprint
    ON agent_registrations(cert_fingerprint);

CREATE INDEX IF NOT EXISTS idx_agent_reg_tenant
    ON agent_registrations(tenant_id);

CREATE INDEX IF NOT EXISTS idx_agent_reg_agent_id
    ON agent_registrations(tenant_id, agent_id);

CREATE INDEX IF NOT EXISTS idx_agent_reg_status
    ON agent_registrations(status);

-- ---------------------------------------------------------------------------
-- Grants (RLS policy already attached in 001)
-- ---------------------------------------------------------------------------

GRANT SELECT, INSERT, UPDATE ON TABLE agent_registrations TO kcc_app;

COMMIT;
