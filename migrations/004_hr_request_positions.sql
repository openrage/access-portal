-- 004_hr_request_positions.sql

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'hr_position_kind') THEN
    CREATE TYPE hr_position_kind AS ENUM ('requested', 'current', 'add', 'remove');
  END IF;
END $$;

CREATE TABLE IF NOT EXISTS hr_request_positions (
  request_id   BIGINT NOT NULL REFERENCES hr_requests(request_id) ON DELETE CASCADE,
  job_code_id  BIGINT NOT NULL REFERENCES job_codes(job_code_id) ON DELETE RESTRICT,
  kind         hr_position_kind NOT NULL,
  sort_order   SMALLINT NOT NULL DEFAULT 1,
  PRIMARY KEY (request_id, job_code_id, kind)
);

CREATE INDEX IF NOT EXISTS idx_hr_request_positions_req
  ON hr_request_positions(request_id);

-- Backfill legacy jobcode links (existing data) as 'requested'
INSERT INTO hr_request_positions (request_id, job_code_id, kind, sort_order)
SELECT request_id, job_code_id, 'requested'::hr_position_kind, sort_order
FROM hr_request_jobcodes
ON CONFLICT DO NOTHING;
