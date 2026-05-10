-- Junction table linking departments to their typical job codes.
-- A department can have many job codes; a job code can belong to many departments.
CREATE TABLE IF NOT EXISTS department_job_codes (
    department_id BIGINT NOT NULL REFERENCES departments(department_id) ON DELETE CASCADE,
    job_code_id   BIGINT NOT NULL REFERENCES job_codes(job_code_id)   ON DELETE CASCADE,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (department_id, job_code_id)
);

CREATE INDEX IF NOT EXISTS idx_djc_department ON department_job_codes(department_id);
CREATE INDEX IF NOT EXISTS idx_djc_job_code   ON department_job_codes(job_code_id);
