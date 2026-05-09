-- 036_custom_fields_show_on_forms.sql
-- Per-form visibility flags for custom fields. Lets admins choose which
-- HR forms (New Hire / Transfer / Termination / Rehire) each custom field
-- appears on. Defaults are all TRUE so existing fields keep showing
-- everywhere — no behavior change until an admin toggles one off.

ALTER TABLE people_custom_fields
    ADD COLUMN IF NOT EXISTS show_on_new_hire    BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN IF NOT EXISTS show_on_transfer    BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN IF NOT EXISTS show_on_termination BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN IF NOT EXISTS show_on_rehire      BOOLEAN NOT NULL DEFAULT TRUE;
