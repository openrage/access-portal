-- 003_ingress_queue.sql
-- Async queue for accepted ingress envelopes. Worker pool consumes via
-- SELECT ... FOR UPDATE SKIP LOCKED.
-- Depends on 001_row_level_security.sql (kcc_app role + set_tenant_context).

BEGIN;

CREATE TABLE IF NOT EXISTS ingress_queue (
    id              bigserial PRIMARY KEY,
    ack_id          uuid NOT NULL UNIQUE,
    tenant_id       uuid NOT NULL,
    agent_id        text,
    payload_blob    bytea NOT NULL,
    schema_version  text NOT NULL,
    enqueued_at     timestamptz NOT NULL DEFAULT now(),
    claimed_at      timestamptz,
    claimed_by      text,
    status          text NOT NULL DEFAULT 'pending'
                    CHECK (status IN ('pending', 'claimed', 'processed', 'failed', 'dlq'))
);

CREATE INDEX IF NOT EXISTS idx_ingress_queue_status_enqueued
    ON ingress_queue(status, enqueued_at)
    WHERE status = 'pending';

CREATE INDEX IF NOT EXISTS idx_ingress_queue_tenant
    ON ingress_queue(tenant_id);

CREATE INDEX IF NOT EXISTS idx_ingress_queue_claimed
    ON ingress_queue(claimed_at)
    WHERE status = 'claimed';

ALTER TABLE ingress_queue ENABLE ROW LEVEL SECURITY;
ALTER TABLE ingress_queue FORCE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS tenant_isolation ON ingress_queue;
CREATE POLICY tenant_isolation ON ingress_queue
    USING (tenant_id = current_setting('app.tenant_id')::uuid)
    WITH CHECK (tenant_id = current_setting('app.tenant_id')::uuid);

REVOKE ALL ON TABLE ingress_queue FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE ON TABLE ingress_queue TO kcc_app;
GRANT USAGE, SELECT ON SEQUENCE ingress_queue_id_seq TO kcc_app;

COMMIT;
