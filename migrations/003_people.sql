-- 003_people.sql

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'person_status') THEN
    CREATE TYPE person_status AS ENUM ('active', 'terminated');
  END IF;
END $$;

CREATE TABLE IF NOT EXISTS people (
  person_id        BIGSERIAL PRIMARY KEY,
  badge_number     TEXT NOT NULL UNIQUE,  -- keep as TEXT to preserve leading zeros
  first_name       TEXT NOT NULL,
  last_name        TEXT NOT NULL,
  prox_card_number TEXT NULL,
  status           person_status NOT NULL DEFAULT 'active',
  created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS person_job_codes (
  person_id   BIGINT NOT NULL REFERENCES people(person_id) ON DELETE CASCADE,
  job_code_id BIGINT NOT NULL REFERENCES job_codes(job_code_id) ON DELETE RESTRICT,
  start_date  DATE NOT NULL,
  end_date    DATE NULL,
  PRIMARY KEY (person_id, job_code_id, start_date)
);

CREATE INDEX IF NOT EXISTS idx_person_job_codes_active
  ON person_job_codes(person_id)
  WHERE end_date IS NULL;
