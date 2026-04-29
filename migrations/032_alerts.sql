-- 032_alerts.sql
-- Persistent alert event log for compliance and operations alerting.

CREATE TABLE IF NOT EXISTS alert_events (
    alert_id        BIGSERIAL    PRIMARY KEY,
    alert_type      VARCHAR(100) NOT NULL,
    severity        VARCHAR(20)  NOT NULL DEFAULT 'warning'
                    CHECK (severity IN ('info', 'warning', 'critical')),
    title           TEXT         NOT NULL,
    message         TEXT         NOT NULL,
    details         JSONB,
    is_acknowledged BOOLEAN      NOT NULL DEFAULT FALSE,
    acknowledged_by VARCHAR(100),
    acknowledged_at TIMESTAMPTZ,
    email_sent      BOOLEAN      NOT NULL DEFAULT FALSE,
    email_sent_at   TIMESTAMPTZ,
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_alert_events_type    ON alert_events(alert_type);
CREATE INDEX IF NOT EXISTS idx_alert_events_acked   ON alert_events(is_acknowledged);
CREATE INDEX IF NOT EXISTS idx_alert_events_created ON alert_events(created_at DESC);

-- Extend audit log summary for alert actions (no schema change needed;
-- alert_generated / alert_acknowledged / alert_acknowledge_all are new action strings).
