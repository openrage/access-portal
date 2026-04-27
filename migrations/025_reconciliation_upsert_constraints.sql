-- Enable idempotent re-reconciliation without losing manual links.
--
-- Two partial unique indexes define the natural key for each row type:
--   import rows   → one result per connector import   (import_id IS NOT NULL)
--   no-import rows→ one result per person × source    (import_id IS NULL, person_id IS NOT NULL)
--
-- INSERT ... ON CONFLICT ... DO UPDATE in insertResult() uses these indexes to
-- refresh reconciliation data while leaving manual link columns untouched.

CREATE UNIQUE INDEX IF NOT EXISTS uq_recon_results_import_id
    ON reconciliation_results (import_id)
    WHERE import_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_recon_results_no_import
    ON reconciliation_results (person_id, source_system)
    WHERE import_id IS NULL
      AND person_id IS NOT NULL;
