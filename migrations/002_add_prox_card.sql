-- 002_add_prox_card.sql
ALTER TABLE hr_requests
  ADD COLUMN IF NOT EXISTS prox_card_number TEXT;
