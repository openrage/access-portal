-- Custom field types
CREATE TYPE custom_field_type AS ENUM ('text', 'number', 'date', 'select', 'boolean');

-- Field definitions managed by admins
CREATE TABLE IF NOT EXISTS people_custom_fields (
    field_id    BIGSERIAL PRIMARY KEY,
    field_label TEXT NOT NULL,
    field_name  TEXT NOT NULL UNIQUE,
    field_type  custom_field_type NOT NULL DEFAULT 'text',
    field_options TEXT,          -- JSON array of strings for 'select' type
    is_required   BOOLEAN NOT NULL DEFAULT FALSE,
    show_in_list  BOOLEAN NOT NULL DEFAULT FALSE,
    sort_order    SMALLINT NOT NULL DEFAULT 0,
    active        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Per-person values (EAV)
CREATE TABLE IF NOT EXISTS people_custom_field_values (
    value_id    BIGSERIAL PRIMARY KEY,
    person_id   BIGINT NOT NULL REFERENCES people(person_id) ON DELETE CASCADE,
    field_id    BIGINT NOT NULL REFERENCES people_custom_fields(field_id) ON DELETE CASCADE,
    field_value TEXT,
    updated_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (person_id, field_id)
);

CREATE INDEX IF NOT EXISTS idx_pcfv_person_id ON people_custom_field_values(person_id);
CREATE INDEX IF NOT EXISTS idx_pcfv_field_id  ON people_custom_field_values(field_id);
