-- Drop the old messy table
DROP TABLE IF EXISTS connector_group_system;

-- Create clean version (one system per connector for now)
CREATE TABLE connector_system (
    mapping_id BIGSERIAL PRIMARY KEY,
    connector_key TEXT NOT NULL,
    system_id BIGINT NOT NULL REFERENCES systems(system_id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    
    UNIQUE (connector_key)                    -- One system per connector
);

CREATE INDEX IF NOT EXISTS idx_connector_system_connector_key 
    ON connector_system(connector_key);

CREATE INDEX IF NOT EXISTS idx_connector_system_system_id 
    ON connector_system(system_id);

-- Rename the table back to original name so we don't have to change class names everywhere
ALTER TABLE connector_system RENAME TO connector_group_system;