-- MEMOLOG Non-Destructive Migration v3.1:
-- 1. Optional-email Customer account recovery (security question + hashed answer on users)
-- 2. Support unknown customer item prices (nullable estimated_purchase_total + has_unknown_prices flag)
-- Safe to run multiple times (idempotent). Preserves all existing tables and data.

BEGIN;

-- Ensure users.email is nullable for username-only Customer & Rider accounts
ALTER TABLE users
    ALTER COLUMN email DROP NOT NULL;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS recovery_question VARCHAR(180) NULL,
    ADD COLUMN IF NOT EXISTS recovery_answer_hash VARCHAR(255) NULL;

-- Allow NULL estimated_purchase_total so unknown prices are NEVER forced to 0.00
ALTER TABLE customer_orders
    ALTER COLUMN estimated_purchase_total DROP NOT NULL,
    ALTER COLUMN estimated_purchase_total DROP DEFAULT;

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS has_unknown_prices BOOLEAN NOT NULL DEFAULT FALSE;

COMMIT;
