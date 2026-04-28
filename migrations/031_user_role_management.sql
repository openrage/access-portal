-- Portal user accounts (auto-created on login, or manually pre-created)
CREATE TABLE IF NOT EXISTS portal_users (
    user_id      BIGSERIAL PRIMARY KEY,
    username     VARCHAR(100) NOT NULL UNIQUE,
    display_name VARCHAR(255),
    email        VARCHAR(255),
    ad_roles     JSONB NOT NULL DEFAULT '[]',
    manual_roles JSONB NOT NULL DEFAULT '[]',
    status       VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    ad_synced_at TIMESTAMPTZ,
    notes        TEXT,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_portal_users_username ON portal_users(username);
CREATE INDEX IF NOT EXISTS idx_portal_users_status   ON portal_users(status);

-- AD group DN → portal role mappings (replaces hard-coded ad.php role_groups)
CREATE TABLE IF NOT EXISTS ad_group_role_mappings (
    mapping_id    BIGSERIAL PRIMARY KEY,
    ad_group_dn   TEXT NOT NULL,
    ad_group_name VARCHAR(255) NOT NULL DEFAULT '',
    portal_role   VARCHAR(50)  NOT NULL,
    enabled       BOOLEAN NOT NULL DEFAULT true,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (ad_group_dn, portal_role)
);

-- AD sync run history
CREATE TABLE IF NOT EXISTS ad_sync_log (
    log_id        BIGSERIAL PRIMARY KEY,
    triggered_by  VARCHAR(100),
    status        VARCHAR(20) NOT NULL,
    users_created INT NOT NULL DEFAULT 0,
    users_updated INT NOT NULL DEFAULT 0,
    users_skipped INT NOT NULL DEFAULT 0,
    error_message TEXT,
    details       JSONB,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_ad_sync_log_created ON ad_sync_log(created_at DESC);
