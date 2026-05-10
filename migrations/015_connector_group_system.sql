-- 015_connector_group_system.sql

CREATE TABLE IF NOT EXISTS connector_group_system (
  mapping_id BIGSERIAL PRIMARY KEY,
  connector_key TEXT NOT NULL,
  group_name TEXT NOT NULL,
  system_id BIGINT NOT NULL REFERENCES systems(system_id) ON DELETE CASCADE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (connector_key, group_name)
);

CREATE INDEX IF NOT EXISTS idx_connector_group_system_connector_key ON connector_group_system(connector_key);
CREATE INDEX IF NOT EXISTS idx_connector_group_system_system_id ON connector_group_system(system_id);