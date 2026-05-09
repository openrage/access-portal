-- 033_email_notifications.sql
-- Configurable, module-friendly email notification system.
--
-- Core flows (new_hire, transfer, termination, rehire, never_started) and
-- module-registered events all share this configuration surface. Admins
-- can enable/disable events, edit subject/body templates, and manage
-- recipient groups via /admin/email-notifications.

CREATE TABLE IF NOT EXISTS email_events (
    event_key              VARCHAR(100) PRIMARY KEY,
    label                  VARCHAR(200) NOT NULL,
    description            TEXT,
    source                 VARCHAR(100) NOT NULL DEFAULT 'core',
    subject_template       TEXT         NOT NULL,
    body_template          TEXT         NOT NULL,
    available_placeholders JSONB        NOT NULL DEFAULT '[]'::jsonb,
    enabled                BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at             TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at             TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS email_event_recipients (
    recipient_id   BIGSERIAL    PRIMARY KEY,
    event_key      VARCHAR(100) NOT NULL REFERENCES email_events(event_key) ON DELETE CASCADE,
    email          VARCHAR(255) NOT NULL,
    label          VARCHAR(200),
    recipient_type VARCHAR(10)  NOT NULL DEFAULT 'to'
                   CHECK (recipient_type IN ('to', 'cc', 'bcc')),
    enabled        BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at     TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_email_event_recipients_event ON email_event_recipients(event_key);
