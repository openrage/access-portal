-- Adds a persistent administrator-controlled flag to reconciliation_results.
--
-- When is_service_account = TRUE the row is always rendered as a Service Account
-- regardless of name-pattern auto-detection. The flag survives re-reconciliation
-- (clearOldResults preserves it the same way it preserves manual links).

ALTER TABLE reconciliation_results
    ADD COLUMN IF NOT EXISTS is_service_account BOOLEAN NOT NULL DEFAULT FALSE;

CREATE INDEX IF NOT EXISTS idx_recon_is_service_account
    ON reconciliation_results (is_service_account)
    WHERE is_service_account = TRUE;

-- Back-fill any rows whose issues column already contains 'service_account'
-- (written by the auto-detection path before this column existed).
UPDATE reconciliation_results
   SET is_service_account = TRUE
 WHERE issues @> '["service_account"]'
   AND is_service_account = FALSE;
