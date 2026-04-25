-- 014_reconciliation_results.sql

CREATE TABLE IF NOT EXISTS reconciliation_results (
  result_id BIGSERIAL PRIMARY KEY,
  import_id BIGINT NOT NULL REFERENCES connector_imports(import_id) ON DELETE CASCADE,
  person_id BIGINT NULL REFERENCES people(person_id) ON DELETE CASCADE,
  confidence_score INTEGER NOT NULL CHECK (confidence_score >= 0 AND confidence_score <= 100),
  issues JSONB NOT NULL DEFAULT '[]'::jsonb, -- array of issues: ['ghost', 'over_privileged', 'missing_access', 'orphaned_access']
  matched_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  details JSONB NOT NULL DEFAULT '{}'::jsonb, -- additional details like matched_fields, access_comparison
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_reconciliation_results_import_id ON reconciliation_results(import_id);
CREATE INDEX IF NOT EXISTS idx_reconciliation_results_person_id ON reconciliation_results(person_id);
CREATE INDEX IF NOT EXISTS idx_reconciliation_results_confidence ON reconciliation_results(confidence_score);