-- MEMOLOG v4.2 Rollback (Non-Destructive for earlier tables)
BEGIN;

ALTER TABLE customer_orders DROP CONSTRAINT IF EXISTS chk_customer_orders_max_spending_limit;
ALTER TABLE customer_orders DROP CONSTRAINT IF EXISTS chk_customer_orders_substitution_pref;
ALTER TABLE customer_orders DROP COLUMN IF EXISTS max_spending_limit;
ALTER TABLE customer_orders DROP COLUMN IF EXISTS substitution_preference;
ALTER TABLE customer_orders DROP COLUMN IF EXISTS customer_confirmed_at;
ALTER TABLE customer_orders DROP COLUMN IF EXISTS finalized_at;

COMMIT;
