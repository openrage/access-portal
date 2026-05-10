-- 023_add_source_system_to_reconciliation_results.sql
-- Allows results to be scoped and cleared per connector independently,
-- so reconciling CMP no longer destroys Active Directory results.

ALTER TABLE reconciliation_results
    ADD COLUMN IF NOT EXISTS source_system TEXT;

CREATE INDEX IF NOT EXISTS idx_recon_results_source_system
    ON reconciliation_results (source_system);
