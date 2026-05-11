-- 005_identity_account_entitlement.sql
-- Promote Phase 2 stubs of identities/accounts/entitlement_grants to their
-- Phase 5 production shapes. RLS already enabled by 001; this migration
-- only adds columns, constraints, and indexes.
--
-- Hash columns (employee_id_hash, email_hash) are stored alongside the
-- canonical plaintext to support both the SDC identity_hint matching path
-- (hashes from on-prem) and the HRIS sync path (plaintext from a tenant-
-- internal system). Plaintext is kept tenant-scoped, RLS-protected, and
-- never crosses the SaaS boundary outbound.

BEGIN;

-- ---------------------------------------------------------------------------
-- identities
-- ---------------------------------------------------------------------------

ALTER TABLE identities
    ADD COLUMN IF NOT EXISTS employee_id        text,
    ADD COLUMN IF NOT EXISTS employee_id_hash   text,
    ADD COLUMN IF NOT EXISTS email_canonical    text,
    ADD COLUMN IF NOT EXISTS email_hash         text,
    ADD COLUMN IF NOT EXISTS display_name       text,
    ADD COLUMN IF NOT EXISTS dob                date,
    ADD COLUMN IF NOT EXISTS status             text,
    ADD COLUMN IF NOT EXISTS updated_at         timestamptz NOT NULL DEFAULT now();

CREATE UNIQUE INDEX IF NOT EXISTS uq_identities_tenant_employee_id
    ON identities(tenant_id, employee_id)
    WHERE employee_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_identities_tenant_email_canonical
    ON identities(tenant_id, email_canonical)
    WHERE email_canonical IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_identities_tenant_employee_id_hash
    ON identities(tenant_id, employee_id_hash)
    WHERE employee_id_hash IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_identities_tenant_email_hash
    ON identities(tenant_id, email_hash)
    WHERE email_hash IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_identities_tenant_status
    ON identities(tenant_id, status);

-- ---------------------------------------------------------------------------
-- accounts
-- ---------------------------------------------------------------------------

ALTER TABLE accounts
    ADD COLUMN IF NOT EXISTS identity_id        uuid,
    ADD COLUMN IF NOT EXISTS source_id          text,
    ADD COLUMN IF NOT EXISTS source_type        text,
    ADD COLUMN IF NOT EXISTS external_id        text,
    ADD COLUMN IF NOT EXISTS account_status     text,
    ADD COLUMN IF NOT EXISTS last_observed_at   timestamptz,
    ADD COLUMN IF NOT EXISTS updated_at         timestamptz NOT NULL DEFAULT now();

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'accounts_identity_fk'
    ) THEN
        ALTER TABLE accounts
            ADD CONSTRAINT accounts_identity_fk
            FOREIGN KEY (identity_id) REFERENCES identities(id) ON DELETE SET NULL;
    END IF;
END
$$;

CREATE UNIQUE INDEX IF NOT EXISTS uq_accounts_tenant_source_external
    ON accounts(tenant_id, source_id, external_id)
    WHERE source_id IS NOT NULL AND external_id IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_accounts_tenant_identity
    ON accounts(tenant_id, identity_id);

CREATE INDEX IF NOT EXISTS idx_accounts_tenant_source_type
    ON accounts(tenant_id, source_type);

CREATE INDEX IF NOT EXISTS idx_accounts_last_observed
    ON accounts(tenant_id, last_observed_at);

-- ---------------------------------------------------------------------------
-- entitlement_grants
-- ---------------------------------------------------------------------------

ALTER TABLE entitlement_grants
    ADD COLUMN IF NOT EXISTS account_id          uuid,
    ADD COLUMN IF NOT EXISTS entitlement_key     text,
    ADD COLUMN IF NOT EXISTS observed_at         timestamptz,
    ADD COLUMN IF NOT EXISTS removed_at          timestamptz,
    ADD COLUMN IF NOT EXISTS updated_at          timestamptz NOT NULL DEFAULT now();

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'entitlement_grants_account_fk'
    ) THEN
        ALTER TABLE entitlement_grants
            ADD CONSTRAINT entitlement_grants_account_fk
            FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE;
    END IF;
END
$$;

CREATE UNIQUE INDEX IF NOT EXISTS uq_entitlement_grants_tenant_account_key
    ON entitlement_grants(tenant_id, account_id, entitlement_key)
    WHERE account_id IS NOT NULL AND entitlement_key IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_entitlement_grants_tenant_key
    ON entitlement_grants(tenant_id, entitlement_key);

CREATE INDEX IF NOT EXISTS idx_entitlement_grants_active
    ON entitlement_grants(tenant_id, account_id)
    WHERE removed_at IS NULL;

-- ---------------------------------------------------------------------------
-- Grants (RLS already attached in 001)
-- ---------------------------------------------------------------------------

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE identities, accounts, entitlement_grants TO kcc_app;

COMMIT;
