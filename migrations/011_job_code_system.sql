-- 011_job_code_system.sql

CREATE TABLE IF NOT EXISTS job_code_system (
  job_code_id BIGINT NOT NULL REFERENCES job_codes(job_code_id) ON DELETE CASCADE,
  system_id   BIGINT NOT NULL REFERENCES systems(system_id) ON DELETE CASCADE,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (job_code_id, system_id)
);