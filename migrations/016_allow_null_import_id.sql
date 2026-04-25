-- Allow null import_id for person-centric reconciliation
ALTER TABLE reconciliation_results ALTER COLUMN import_id DROP NOT NULL;