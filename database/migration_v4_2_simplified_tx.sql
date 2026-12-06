-- MEMOLOG v4.2 Non-Destructive Migration: Simplified One-Way Transaction Workflow
-- Preserves all existing records and tables. Safe to re-run (idempotent).

BEGIN;

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS max_spending_limit NUMERIC(10,2) NULL;

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS substitution_preference VARCHAR(32) NOT NULL DEFAULT 'ask_first';

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS customer_confirmed_at TIMESTAMP NULL;

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS finalized_at TIMESTAMP NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'chk_customer_orders_max_spending_limit'
    ) THEN
        ALTER TABLE customer_orders
            ADD CONSTRAINT chk_customer_orders_max_spending_limit
            CHECK (max_spending_limit IS NULL OR max_spending_limit >= 0);
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'chk_customer_orders_substitution_pref'
    ) THEN
        ALTER TABLE customer_orders
            ADD CONSTRAINT chk_customer_orders_substitution_pref
            CHECK (substitution_preference IN ('allow_similar', 'ask_first', 'no_substitution'));
    END IF;
END $$;

COMMIT;
