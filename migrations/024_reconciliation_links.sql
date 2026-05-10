-- Adds manual person-linking support to reconciliation_results.
--
-- link_status values:
--   'auto'     – person_id was set by the reconciliation engine
--   'manual'   – linked_person_id was set by a user action
--   'unlinked' – no person matched and none has been manually linked

ALTER TABLE reconciliation_results
    ADD COLUMN IF NOT EXISTS linked_person_id BIGINT   NULL REFERENCES people(person_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS link_status       TEXT     NOT NULL DEFAULT 'unlinked',
    ADD COLUMN IF NOT EXISTS linked_by         TEXT     NULL,
    ADD COLUMN IF NOT EXISTS linked_at         TIMESTAMPTZ NULL;

-- Back-fill rows that already have an auto-matched person_id
UPDATE reconciliation_results
   SET link_status = 'auto'
 WHERE person_id IS NOT NULL
   AND link_status = 'unlinked';

CREATE INDEX IF NOT EXISTS idx_recon_link_status      ON reconciliation_results(link_status);
CREATE INDEX IF NOT EXISTS idx_recon_linked_person_id ON reconciliation_results(linked_person_id);
