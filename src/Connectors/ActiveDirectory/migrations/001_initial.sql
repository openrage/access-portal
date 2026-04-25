-- 001_initial.sql

CREATE TABLE IF NOT EXISTS ad_users (
  uid TEXT PRIMARY KEY,
  badge_number TEXT NOT NULL UNIQUE,
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  prox_card_number TEXT,
  email TEXT,
  imported_at TIMESTAMPTZ NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

--INSERT INTO ad_users (uid, badge_number, first_name, last_name, prox_card_number, email)
--VALUES
--  ('ad-1001', '1001', 'Alice', 'Adams', '123456', 'alice.adams@example.com'),
--  ('ad-1002', '1002', 'Bob', 'Benson', '123457', 'bob.benson@example.com')
--ON CONFLICT (uid) DO NOTHING;
