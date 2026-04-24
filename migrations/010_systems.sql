-- 010_systems.sql

CREATE TABLE IF NOT EXISTS systems (
  system_id     BIGSERIAL PRIMARY KEY,
  system_name   TEXT NOT NULL UNIQUE,
  description   TEXT,
  active        BOOLEAN NOT NULL DEFAULT TRUE,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);