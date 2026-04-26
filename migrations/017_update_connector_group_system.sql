ALTER TABLE connector_group_system 
DROP CONSTRAINT IF EXISTS connector_group_system_connector_key_group_name_key;

ALTER TABLE connector_group_system 
ADD CONSTRAINT connector_system_unique 
UNIQUE (connector_key, group_name, system_id);