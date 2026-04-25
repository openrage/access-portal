-- 013_connector_imports.sql

CREATE TABLE IF NOT EXISTS connector_imports (
  import_id BIGSERIAL PRIMARY KEY,
  source_system TEXT NOT NULL,
  external_id TEXT NOT NULL,
  badge_number TEXT,
  full_name TEXT,
  raw_data JSONB NOT NULL,
  imported_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (source_system, external_id)
);
