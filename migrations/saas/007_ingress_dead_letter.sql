-- 007_ingress_dead_letter.sql
-- Permanent failure park for ingress_queue rows that exceeded retry budget
-- or hit non-retryable errors during normalization.
--
-- Depends on 001_row_level_security.sql and 003_ingress_queue.sql.

BEGIN;

CREATE TABLE IF NOT EXISTS ingress_dead_letter (
    id              bigserial PRIMARY KEY,
    tenant_id       uuid NOT NULL,
    original_row_id bigint NOT NULL,
    ack_id          uuid NOT NULL,
    agent_id        text,
    schema_version  text NOT NULL,
    payload_blob    bytea NOT NULL,
    parked_at       timestamptz NOT NULL DEFAULT now(),
    reason          text NOT NULL,
    replayed_at     timestamptz,
    replay_run_id   uuid
);

CREATE INDEX IF NOT EXISTS idx_ingress_dlq_tenant
    ON ingress_dead_letter(tenant_id);

CREATE INDEX IF NOT EXISTS idx_ingress_dlq_parked_at
    ON ingress_dead_letter(parked_at DESC);

CREATE INDEX IF NOT EXISTS idx_ingress_dlq_unreplayed
    ON ingress_dead_letter(tenant_id, parked_at)
    WHERE replayed_at IS NULL;

ALTER TABLE ingress_dead_letter ENABLE ROW LEVEL SECURITY;
ALTER TABLE ingress_dead_letter FORCE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS tenant_isolation ON ingress_dead_letter;
CREATE POLICY tenant_isolation ON ingress_dead_letter
    USING (tenant_id = current_setting('app.tenant_id')::uuid)
    WITH CHECK (tenant_id = current_setting('app.tenant_id')::uuid);

REVOKE ALL ON TABLE ingress_dead_letter FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE ON TABLE ingress_dead_letter TO kcc_app;
GRANT USAGE, SELECT ON SEQUENCE ingress_dead_letter_id_seq TO kcc_app;

COMMIT;
