-- 034_email_template_groups.sql
-- Allow multiple templates per email event. Each template (a "group") owns
-- its own subject, body, and recipient list — so e.g. Helpdesk can get the
-- detailed access list while Management gets a one-line summary, both fired
-- by the same event.

CREATE TABLE IF NOT EXISTS email_template_groups (
    group_id         BIGSERIAL    PRIMARY KEY,
    event_key        VARCHAR(100) NOT NULL REFERENCES email_events(event_key) ON DELETE CASCADE,
    name             VARCHAR(200) NOT NULL,
    subject_template TEXT         NOT NULL,
    body_template    TEXT         NOT NULL,
    enabled          BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_email_template_groups_event ON email_template_groups(event_key);

-- Migrate existing single-template events into a "Default" group.
INSERT INTO email_template_groups (event_key, name, subject_template, body_template, enabled)
SELECT e.event_key, 'Default', e.subject_template, e.body_template, TRUE
FROM email_events e
WHERE EXISTS (SELECT 1 FROM information_schema.columns
              WHERE table_name = 'email_events' AND column_name = 'subject_template')
  AND NOT EXISTS (
    SELECT 1 FROM email_template_groups g WHERE g.event_key = e.event_key
);

-- Recipients now hang off groups, not events directly.
ALTER TABLE email_event_recipients
    ADD COLUMN IF NOT EXISTS group_id BIGINT REFERENCES email_template_groups(group_id) ON DELETE CASCADE;

UPDATE email_event_recipients r
   SET group_id = g.group_id
  FROM email_template_groups g
 WHERE r.group_id IS NULL
   AND g.event_key = r.event_key
   AND g.name      = 'Default';

-- Drop any orphan recipients that couldn't be migrated, then enforce NOT NULL.
DELETE FROM email_event_recipients WHERE group_id IS NULL;
ALTER TABLE email_event_recipients ALTER COLUMN group_id SET NOT NULL;

ALTER TABLE email_event_recipients DROP COLUMN IF EXISTS event_key;

ALTER TABLE email_events DROP COLUMN IF EXISTS subject_template;
ALTER TABLE email_events DROP COLUMN IF EXISTS body_template;

CREATE INDEX IF NOT EXISTS idx_email_event_recipients_group ON email_event_recipients(group_id);
