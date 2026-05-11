-- 004_enrollment_tokens.sql
-- One-time tokens issued out-of-band to bootstrap an Agent. Hashed at rest;
-- the plaintext token never touches the database.
-- Depends on 001_row_level_security.sql.

BEGIN;

CREATE TABLE IF NOT EXISTS enrollment_tokens (
    id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id             uuid NOT NULL,
    token_hash            text NOT NULL UNIQUE,
    issued_at             timestamptz NOT NULL DEFAULT now(),
    issued_by             uuid NOT NULL,
    expires_at            timestamptz NOT NULL,
    consumed_at           timestamptz,
    consumed_by_agent_id  text,
    CONSTRAINT enrollment_tokens_consumption_consistency
        CHECK ((consumed_at IS NULL AND consumed_by_agent_id IS NULL)
            OR (consumed_at IS NOT NULL AND consumed_by_agent_id IS NOT NULL))
);

CREATE INDEX IF NOT EXISTS idx_enroll_tokens_tenant
    ON enrollment_tokens(tenant_id);

CREATE INDEX IF NOT EXISTS idx_enroll_tokens_unconsumed
    ON enrollment_tokens(expires_at)
    WHERE consumed_at IS NULL;

ALTER TABLE enrollment_tokens ENABLE ROW LEVEL SECURITY;
ALTER TABLE enrollment_tokens FORCE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS tenant_isolation ON enrollment_tokens;
CREATE POLICY tenant_isolation ON enrollment_tokens
    USING (tenant_id = current_setting('app.tenant_id')::uuid)
    WITH CHECK (tenant_id = current_setting('app.tenant_id')::uuid);

REVOKE ALL ON TABLE enrollment_tokens FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE ON TABLE enrollment_tokens TO kcc_app;

COMMIT;
